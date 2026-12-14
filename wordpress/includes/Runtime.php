<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\Clock;
use BitcoinDonations\Config;
use BitcoinDonations\ConfigException;
use BitcoinDonations\Donations;
use BitcoinDonations\Http\HttpClient;
use BitcoinDonations\Setup;
use BitcoinDonations\Widget\WidgetRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the plugin decides, with every WordPress dependency handed in (options, HTTP client, clock).
 * It turns the stored settings into the core's configuration and asks the core; it has no address, payment or
 * validation logic of its own. The WordPress layer only passes values in and prints what comes out.
 */
final class Runtime
{
    public const SETTINGS_OPTION = 'bitcoin_donations_settings';
    public const CONFIRMED_OPTION = 'bitcoin_donations_confirmed';
    /** Time of the last scheduled run of the background check (started, not necessarily finished): proof that WP-cron works. */
    public const ATTEMPT_OPTION = 'bitcoin_donations_attempt';
    /** Seconds after which a background check that should have run (every minute) is reported as not running. */
    public const CRON_STALL_SECONDS = 300;

    private OptionStateStore $store;

    public function __construct(
        private readonly Options $options,
        private readonly HttpClient $http,
        private readonly Clock $clock,
        private readonly string $defaultLabel,
        private readonly ?HttpClient $lightningHttp = null,
        private readonly string $keySecret = ''
    ) {
        $this->store = new OptionStateStore( $options, $clock );
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return SettingsSanitizer::withDefaults( $this->options->get( self::SETTINGS_OPTION ) );
    }

    /** The text of the chosen on-chain source (empty when the owner leaves it empty, which with a Lightning entry means Lightning only). */
    public function onchainText( array $s ): string
    {
        return trim( match ( $s['mode'] ) { 'list' => $s['addresses'], 'address' => $s['address'], default => $s['wallet'] } );
    }

    /** Whether the on-chain source is chosen and filled in. */
    public function hasOnchainInput( ?array $settings = null ): bool
    {
        return $this->onchainText( $settings ?? $this->settings() ) !== '';
    }

    /** Whether the payment-check service is ever asked with these settings (not for a fixed address or Lightning only). */
    public function checksPayments( ?array $settings = null ): bool
    {
        $s = $settings ?? $this->settings();
        return $s['mode'] !== 'address' && $this->onchainText( $s ) !== '';
    }

    /** Whether the owner has entered anything usable: an on-chain source or a Lightning entry. Nothing is contacted before that. */
    public function hasInput( ?array $settings = null ): bool
    {
        $s = $settings ?? $this->settings();
        return $this->onchainText( $s ) !== '' || trim( $s['lightning_address'] . $s['bolt12_offer'] ) !== '';
    }

    /**
     * What to put where the widget belongs.
     *
     * @param string $button text of the donation button for this one placement (block or shortcode); empty = the site-wide text
     *
     * @return array{kind: 'markup', html: string}|array{kind: 'notice', reason: string}|array{kind: 'empty'}
     *         'notice' is for administrators only; visitors get 'empty' for the same situations.
     */
    public function decideWidget( bool $isAdmin, string $button = '' ): array
    {
        $settings = $this->settings();
        if ( ! $this->hasInput( $settings ) ) {
            return $this->hidden( $isAdmin, 'not_configured' );
        }
        try {
            $config = $this->config( $settings, true, $button );
            $result = ( new Donations( $config, $this->http, $this->clock, $this->store ) )->current();
        } catch ( ConfigException $e ) {
            return $this->hidden( $isAdmin, 'config_error' );
        }
        if ( $result->isOk() ) {
            return [ 'kind' => 'markup', 'html' => WidgetRenderer::markup( $result, $config ) ];
        }
        return $this->hidden( $isAdmin, $result->status );
    }

    /**
     * Runs the payment check when it is due (WP-cron). Page views only ever read the stored state, so no visitor
     * waits for the payment-check service. Does nothing before the addresses are confirmed.
     */
    public function refresh(): void
    {
        $settings = $this->settings();
        if ( ! $this->hasInput( $settings ) ) {
            return;
        }
        $this->options->update( self::ATTEMPT_OPTION, (int) $this->clock->now() ); // before the scan: a long first scan may be cut short before it records a result
        try {
            ( new Donations( $this->config( $settings, true ), $this->http, $this->clock, $this->store ) )->state();
        } catch ( ConfigException $e ) {
            return;
        }
    }

    /**
     * Checks the stored settings with the core.
     * @param array<string, string>|null $settings
     * @return string|null the core's message (technical, English, free of key material), or null when acceptable
     */
    public function validate( ?array $settings = null ): ?string
    {
        $s = $settings ?? $this->settings();
        if ( ! $this->hasInput( $s ) ) {
            return null;
        }
        try {
            $this->config( $s, false )->confirmationAddresses();
        } catch ( ConfigException $e ) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * Checks the optional Lightning entries with the core. They never affect the on-chain widget: an invalid value
     * is ignored (as if not entered) until it is fixed.
     * @param array<string, string>|null $settings
     * @return string|null the core's message, or null when acceptable
     */
    public function validateLightning( ?array $settings = null ): ?string
    {
        $s = $settings ?? $this->settings();
        if ( ! $this->hasInput( $s ) ) {
            return null;
        }
        if ( ! $this->hasOnchainInput( $s ) ) {
            return null; // here the Lightning entries are the whole input; validate() reports them
        }
        try {
            return $this->config( $s, false )->lightningProblem();
        } catch ( ConfigException $e ) {
            return null; // the wallet problem is reported by validate()
        }
    }

    /**
     * Installation report from the core for the settings page. Contacts the payment-check service when the
     * addresses are not confirmed yet (the one test request the owner was told about) and never before input exists.
     *
     * @return array{state: 'unconfigured'}|array{state: 'error', message: string}|array{state: 'ok', report: array<string, mixed>}
     */
    public function inspect(): array
    {
        $settings = $this->settings();
        if ( ! $this->hasInput( $settings ) ) {
            return [ 'state' => 'unconfigured' ];
        }
        try {
            $config = $this->config( $settings, true );
            $report = Setup::inspect( $config, $this->http, $this->clock, null, $this->store );
        } catch ( ConfigException $e ) {
            return [ 'state' => 'error', 'message' => $e->getMessage() ];
        }
        if ( $report['config_error'] !== null ) {
            return [ 'state' => 'error', 'message' => (string) $report['config_error'] ];
        }
        return [ 'state' => 'ok', 'report' => $report ];
    }

    /**
     * Payment-check status for Site Health. Does not contact the service for unconfirmed settings.
     *
     * @return array{status: string, since: ?int, kind: ?string, exhausted: bool}
     *         status: unconfigured | error | unconfirmed | working | waiting | failing
     */
    public function health(): array
    {
        $none = [ 'since' => null, 'kind' => null, 'exhausted' => false ];
        $settings = $this->settings();
        if ( ! $this->hasInput( $settings ) ) {
            return [ 'status' => 'unconfigured' ] + $none;
        }
        try {
            $config = $this->config( $settings, true );
            if ( ! $config->isConfirmed() ) {
                return [ 'status' => 'unconfirmed' ] + $none;
            }
            if ( ! $config->checksPayments() ) {
                return [ 'status' => 'static' ] + $none; // a fixed address or Lightning only: nothing is checked
            }
            $health = Setup::inspect( $config, $this->http, $this->clock, null, $this->store )['health'];
        } catch ( ConfigException $e ) {
            return [ 'status' => 'error' ] + $none;
        }
        $status = $health['working'] ? 'working' : ( $health['kind'] === null ? 'waiting' : 'failing' );
        return [ 'status' => $status, 'since' => $health['since'], 'kind' => $health['kind'], 'exhausted' => $health['exhausted'] ];
    }

    /**
     * Records the owner's confirmation of the first on-chain addresses. The owner types a check value; the form carries
     * the digest of the list it showed, and a list that changed meanwhile is refused. The rules and the list to store
     * come from the core; nothing submitted by the browser is stored, only what the server derived.
     *
     * @param array<string, string> $typed part (onchain) => typed text
     * @return string confirmed | invalid | mismatch | changed | config_error
     */
    public function confirm( array $typed, string $digest ): string
    {
        $settings = $this->settings();
        try {
            $config = $this->config( $settings, true );
            if ( ! hash_equals( $config->confirmationDigest(), $digest ) ) {
                return 'changed';
            }
            $result = $config->confirmTyped( $typed );
            if ( $result['status'] !== 'confirmed' ) {
                return $result['status'];
            }
            $this->options->update( self::CONFIRMED_OPTION, [ 'network' => $settings['network'], 'addresses' => $result['entries'], 'confirmed_at' => (int) $this->clock->now() ] );
        } catch ( ConfigException $e ) {
            return 'config_error';
        }
        return 'confirmed';
    }

    /**
     * Explicit "test connection": asks the payment-check service once about the first address of the saved settings.
     *
     * @return string ok | no_input | not_needed (fixed address or Lightning only) | config_error | a short error code of the failure
     */
    public function testConnection(): string
    {
        $settings = $this->settings();
        if ( ! $this->hasInput( $settings ) ) {
            return 'no_input';
        }
        try {
            $config = $this->config( $settings, false );
            if ( ! $config->checksPayments() ) {
                return 'not_needed';
            }
            $result = Setup::probe( $config, $this->http );
        } catch ( ConfigException $e ) {
            return 'config_error';
        }
        return $result['ok'] ? 'ok' : (string) ( $result['kind'] ?? 'unknown' );
    }

    /**
     * Identifies the saved Lightning entries a check result belongs to. The result travels in the URL, and WordPress
     * sends the owner back to that URL after saving, so a result must show only while this key still matches.
     * The key is keyed with a site secret, so nobody can build a link that shows a result that never happened.
     */
    public function lightningCheckKey(): string
    {
        $settings = $this->settings();
        return substr( hash_hmac( 'sha256', trim( $settings['lightning_address'] ) . "\n" . trim( $settings['bolt12_offer'] ), $this->keySecret ), 0, 10 ); // keyed with the site's secret, so a crafted link cannot show a made-up result
    }

    /**
     * Explicit "check Lightning address": one LNURL-pay lookup against the domain of the saved Lightning address (the
     * core does the request and the judging). A BOLT12 offer has no server to ask, so only its format is reported.
     *
     * @return array{address: string, offer: string, status?: int}|string
     *         config_error | no_input when nothing can be checked; otherwise address: none | ok | format | a failure kind of the
     *         core (unreachable, http_status, http_error, http_redirect, not_json, lnurl_error, not_pay_request, no_callback, bad_limits);
     *         offer: none | valid | invalid
     */
    public function checkLightning(): array|string
    {
        $settings = $this->settings();
        if ( trim( $settings['lightning_address'] . $settings['bolt12_offer'] ) === '' ) {
            return 'no_input';
        }
        try {
            $result = Setup::checkLightning( $this->config( $settings, false ), $this->lightningHttp ?? $this->http );
        } catch ( ConfigException $e ) {
            return 'config_error';
        }
        $out = [
            'address' => $result['address'] === null ? 'none' : ( $result['address']['ok'] ? 'ok' : (string) $result['address']['kind'] ),
            'offer' => $result['offer'] === null ? 'none' : ( $result['offer'] ? 'valid' : 'invalid' ),
        ];
        if ( isset( $result['address']['status'] ) ) {
            $out['status'] = $result['address']['status']; // the HTTP status of an error answer, so the owner can quote it to the provider
        }
        return $out;
    }

    /**
     * Replaces the on-chain source with a list of public signet test addresses (one per line) and saves it. The
     * Lightning entries, the label and the service choice stay as they are. Refused (false) when a confirmed on-chain
     * source is in place: the demo may only start from an empty or still unconfirmed source, never replace a real one.
     */
    public function applyTestAddresses( string $list ): bool
    {
        $settings = $this->settings();
        if ( $this->hasOnchainInput( $settings ) && $this->onchainIsConfirmed( $settings ) ) {
            return false;
        }
        $settings['mode'] = 'list';
        $settings['network'] = 'signet';
        $settings['addresses'] = trim( str_replace( [ "\r\n", "\r" ], "\n", $list ) );
        $this->options->update( self::SETTINGS_OPTION, $settings );
        return true;
    }

    /** @param array<string, string> $settings */
    private function onchainIsConfirmed( array $settings ): bool
    {
        try {
            return $this->config( $settings, true )->isConfirmed();
        } catch ( ConfigException $e ) {
            return false; // an unusable source is not a confirmed one
        }
    }

    /**
     * What the settings page tells the owner, derived from the core's report: what visitors see now, what waits for
     * the owner, and the state of the payment check. Codes only; the page words them.
     *
     * @param array{state: string, report?: array<string, mixed>} $inspection result of inspect()
     * @return array{visible: 'nothing'|'onchain'|'fixed'|'lightning', index: ?int, lightning_too: bool, pending: string[], check: string, checked_at: ?int, since: ?int, kind: ?string, exhausted: bool, cron_stalled: bool}
     *         check: none | unconfirmed | static | first | working | failing | storage
     *         cron_stalled: the check is due every minute but has not run for CRON_STALL_SECONDS (or never ran that long after confirmation)
     */
    public function status( array $inspection ): array
    {
        $out = [ 'visible' => 'nothing', 'index' => null, 'lightning_too' => false, 'pending' => [], 'check' => 'none', 'checked_at' => null, 'since' => null, 'kind' => null, 'exhausted' => false, 'cron_stalled' => false ];
        if ( $inspection['state'] !== 'ok' ) {
            return $out;
        }
        $report = $inspection['report'];
        $out['pending'] = $report['pending'];
        $lightningShown = $report['lightning_address'] !== null || $report['bolt12_offer'] !== null;
        if ( $report['mode'] === 'lightning' ) {
            $out['check'] = 'static';
            $out['visible'] = $lightningShown ? 'lightning' : 'nothing';
            return $out;
        }
        if ( in_array( 'onchain', $report['pending'], true ) ) {
            $out['check'] = 'unconfirmed';
            return $out;
        }
        if ( $report['mode'] === 'fixed' ) {
            $out['check'] = 'static';
            $out['visible'] = 'fixed';
            $out['lightning_too'] = $lightningShown;
            return $out;
        }
        $health = $report['health'];
        if ( $health === null ) {
            return $out;
        }
        $out['exhausted'] = $health['exhausted'];
        $out['checked_at'] = $health['checked_at'] > 0 ? $health['checked_at'] : null;
        $out['since'] = $health['since'];
        $out['kind'] = $health['kind'];
        $out['check'] = match ( true ) {
            $health['working'] === true => 'working',
            $health['kind'] === 'storage' => 'storage',
            $health['kind'] !== null => 'failing',
            default => 'first',
        };
        $out['cron_stalled'] = $this->checkIsOverdue( $out['check'], $out['checked_at'] );
        if ( $health['verified'] ) {
            $out['visible'] = 'onchain';
            $out['index'] = $health['index'] + 1;
            $out['lightning_too'] = $lightningShown;
        }
        return $out;
    }

    /**
     * Whether the every-minute background check is clearly not running: nothing started (or finished) for longer than
     * the stall limit. A run that starts but is cut short before it records a result (a long first scan on a slow
     * host) still counts as running. A failing service is reported elsewhere.
     */
    private function checkIsOverdue( string $check, ?int $checkedAt ): bool
    {
        if ( $check !== 'working' && $check !== 'first' ) {
            return false;
        }
        $attempt = $this->options->get( self::ATTEMPT_OPTION );
        $last = max( $checkedAt ?? 0, is_int( $attempt ) ? $attempt : 0 );
        if ( $last === 0 && $check === 'first' ) {
            $confirmed = $this->options->get( self::CONFIRMED_OPTION );
            $since = is_array( $confirmed ) ? ( $confirmed['confirmed_at'] ?? null ) : null;
            $last = is_int( $since ) ? $since : 0;
        }
        return $last > 0 && $this->clock->now() - $last > self::CRON_STALL_SECONDS;
    }

    /**
     * Builds the core configuration from the settings. Only the active mode's text is passed on, and the stored
     * confirmation counts only when it was made for the network that is selected now (testnet4 and signet derive
     * identical addresses, so the addresses alone could not tell).
     *
     * @param array<string, string> $s
     * @param string $button the placement's own button text, which wins over the site-wide one
     * @throws ConfigException
     */
    private function config( array $s, bool $withConfirmation, string $button = '' ): Config
    {
        $values = [
            'label' => $s['label'] !== '' ? $s['label'] : $this->defaultLabel,
            'network' => $s['network'],
            'check_on_request' => false,
        ];
        $donate = $button !== '' ? $button : $s['button_text'];
        if ( $donate !== '' ) {
            $values['texts'] = [ 'donate' => $donate ]; // the core's own text mechanism; empty keeps the widget's built-in text in the page language
        }
        if ( $s['esplora'] === 'custom' && $s['esplora_url'] !== '' ) {
            $values['esplora_url'] = $s['esplora_url'];
        }
        foreach ( [ 'lightning_address', 'bolt12_offer' ] as $key ) {
            if ( $s[ $key ] !== '' ) {
                $values[ $key ] = $s[ $key ];
            }
        }
        // An empty on-chain source adds no on-chain input: the core then treats the Lightning entries as the whole setup.
        $values += match ( true ) {
            ! $this->hasOnchainInput( $s ) => [],
            $s['mode'] === 'list' => [ 'addresses' => $s['addresses'] ],
            $s['mode'] === 'address' => [ 'address' => $s['address'] ],
            default => $this->walletInput( $s['wallet'], $s['script_type'] ),
        };
        if ( $withConfirmation ) {
            $confirmed = $this->options->get( self::CONFIRMED_OPTION );
            if ( is_array( $confirmed ) && ( $confirmed['network'] ?? null ) === $s['network'] && is_array( $confirmed['addresses'] ?? null ) ) {
                $values['confirmed_addresses'] = array_values( array_filter( $confirmed['addresses'], 'is_string' ) );
            }
        }
        return new Config( $values, '', true );
    }

    /**
     * script_type is only valid together with a bare xpub/tpub (the core rejects it anywhere else), so it is passed
     * on only when the pasted text is exactly such a key.
     *
     * @return array<string, string>
     */
    private function walletInput( string $text, string $scriptType ): array
    {
        if ( $scriptType !== '' && preg_match( '/^\S+$/', $text ) === 1 ) {
            try {
                $key = ExtendedPublicKey::parse( $text );
                if ( $key->scriptHint === null && ! $key->multisigOnly ) {
                    return [ 'xpub' => $text, 'script_type' => $scriptType ];
                }
            } catch ( ConfigException $e ) {
                // not a usable key: the descriptor path below reports the precise reason
            }
        }
        return [ 'descriptor' => $text ];
    }

    /** @return array{kind: 'notice', reason: string}|array{kind: 'empty'} */
    private function hidden( bool $isAdmin, string $reason ): array
    {
        return $isAdmin ? [ 'kind' => 'notice', 'reason' => $reason ] : [ 'kind' => 'empty' ];
    }
}
