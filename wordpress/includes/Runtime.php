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
 * Everything the plugin decides, with every WordPress dependency handed in (options, HTTP client, clock, texts).
 * It turns the stored settings into the core's configuration and asks the core; it has no address, payment or
 * validation logic of its own. The WordPress layer only passes values in and prints what comes out.
 */
final class Runtime
{
    public const SETTINGS_OPTION = 'bitcoin_donations_settings';
    public const CONFIRMED_OPTION = 'bitcoin_donations_confirmed';

    private OptionStateStore $store;

    /**
     * @param array{title: string, copy: string, copied: string} $texts widget texts in the site language
     */
    public function __construct(
        private readonly Options $options,
        private readonly HttpClient $http,
        private readonly Clock $clock,
        private readonly array $texts,
        private readonly string $defaultLabel
    ) {
        $this->store = new OptionStateStore( $options, $clock );
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return SettingsSanitizer::withDefaults( $this->options->get( self::SETTINGS_OPTION ) );
    }

    /** Whether the owner has entered anything in the active mode. Nothing is contacted before that. */
    public function hasInput( ?array $settings = null ): bool
    {
        $s = $settings ?? $this->settings();
        return trim( $s['mode'] === 'list' ? $s['addresses'] : $s['wallet'] ) !== '';
    }

    /**
     * What to put where the widget belongs.
     *
     * @return array{kind: 'markup', html: string}|array{kind: 'notice', reason: string}|array{kind: 'empty'}
     *         'notice' is for administrators only; visitors get 'empty' for the same situations.
     */
    public function decideWidget( bool $isAdmin ): array
    {
        $settings = $this->settings();
        if ( ! $this->hasInput( $settings ) ) {
            return $this->hidden( $isAdmin, 'not_configured' );
        }
        try {
            $config = $this->config( $settings, true );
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
            $health = Setup::inspect( $config, $this->http, $this->clock, null, $this->store )['health'];
        } catch ( ConfigException $e ) {
            return [ 'status' => 'error' ] + $none;
        }
        $status = $health['working'] ? 'working' : ( $health['kind'] === null ? 'waiting' : 'failing' );
        return [ 'status' => $status, 'since' => $health['since'], 'kind' => $health['kind'], 'exhausted' => $health['exhausted'] ];
    }

    /**
     * Records the owner's confirmation. The owner types the last 6 characters of the last of the first addresses
     * (the third one for a wallet); what is stored are the addresses derived here on the server, never anything
     * submitted by the browser.
     *
     * @return string confirmed | invalid | mismatch | config_error
     */
    public function confirm( string $typedSuffix ): string
    {
        $typed = trim( $typedSuffix );
        if ( preg_match( '/^[A-Za-z0-9]{6}$/', $typed ) !== 1 ) {
            return 'invalid';
        }
        $settings = $this->settings();
        try {
            $addresses = $this->config( $settings, false )->confirmationAddresses();
        } catch ( ConfigException $e ) {
            return 'config_error';
        }
        $target = (string) end( $addresses );
        $tail = substr( $target, -6 );
        $isBech32 = preg_match( '/^(bc|tb)1/i', $target ) === 1;
        if ( ! hash_equals( $isBech32 ? strtolower( $tail ) : $tail, $isBech32 ? strtolower( $typed ) : $typed ) ) {
            return 'mismatch';
        }
        $this->options->update( self::CONFIRMED_OPTION, [ 'network' => $settings['network'], 'addresses' => $addresses ] );
        return 'confirmed';
    }

    /**
     * Builds the core configuration from the settings. Only the active mode's text is passed on, and the stored
     * confirmation counts only when it was made for the network that is selected now (testnet4 and signet derive
     * identical addresses, so the addresses alone could not tell).
     *
     * @param array<string, string> $s
     * @throws ConfigException
     */
    private function config( array $s, bool $withConfirmation ): Config
    {
        $values = [
            'label' => $s['label'] !== '' ? $s['label'] : $this->defaultLabel,
            'texts' => $this->texts,
            'network' => $s['network'],
        ];
        if ( $s['esplora'] === 'custom' && $s['esplora_url'] !== '' ) {
            $values['esplora_url'] = $s['esplora_url'];
        }
        $values += $s['mode'] === 'list' ? [ 'addresses' => $s['addresses'] ] : $this->walletInput( $s['wallet'], $s['script_type'] );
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
