<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

use BitcoinDonations\Address\AddressCodec;
use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Import\WalletFileImporter;
use BitcoinDonations\Source\AddressSource;
use BitcoinDonations\Source\DescriptorSource;
use BitcoinDonations\Source\ListSource;

/**
 * Validated owner configuration. Exactly one on-chain input is allowed:
 * descriptor (any pasted wallet text), wallet_file, xpub (+ optional script_type, default wpkh), addresses, addresses_file
 * or address (one fixed address that never moves and is never checked for payments).
 * With none of them but a lightning_address and/or a bolt12_offer the component runs in Lightning-only mode.
 */
final class Config
{
    public const CONFIRM_COUNT = 3;

    /** How many trailing characters of an address the owner types to confirm it. */
    public const CONFIRM_SUFFIX_LENGTH = 6;

    /** Widget texts the owner may override (see docs/appearance.md, "Texts and languages"). */
    public const TEXT_KEYS = [ 'title', 'copy', 'copied', 'open', 'nohandler', 'donate', 'close', 'bitcoin', 'lightning', 'lnurlnote', 'bolt12note' ];

    /** The configuration keys that provide the on-chain part (exactly one of them, or none in Lightning-only mode). */
    private const ONCHAIN_INPUTS = [ 'descriptor', 'wallet_file', 'xpub', 'addresses', 'addresses_file', 'address' ];

    /** Distance cap (K) from the last confirmed receive: the shown index never exceeds lastConfirmed + K - 1. */
    public const PUSH_LIMIT = 15;

    public readonly string $label;
    public readonly int $ttl;
    public readonly ?string $esploraOverride;
    public readonly string $storageDir;
    public readonly string $assetsUrl;
    /** Explicit setup_page value; null means "open while anything is unconfirmed" (see setupPageEnabled()). */
    public readonly ?bool $setupPage;
    /** Whether a visit may start a payment check when it is due: after the response on PHP-FPM/LiteSpeed, otherwise inside the request (about 2 s at most, once per ttl). */
    public readonly bool $checkOnRequest;
    /** @var array<string, string> only the texts the owner set; the widget has built-in texts in many languages */
    public readonly array $texts;
    /** @var string[] */
    public readonly array $confirmedAddresses;

    private ?AddressSource $source = null;
    private ?Network $network = null;
    private ?string $description = null;
    private bool $scriptTypeAssumed = false;

    /**
     * @param array<string, mixed> $values
     * @param bool $managed The host supplies the state store and the asset URLs itself (host integrations,
     *                      @internal); storage_dir and assets_url are then rejected instead of silently ignored.
     */
    public function __construct( private readonly array $values, string $baseDir, bool $managed = false )
    {
        if ( PHP_INT_SIZE !== 8 ) {
            throw new ConfigException( '64-bit PHP is required' );
        }
        $known = [ 'descriptor', 'wallet_file', 'xpub', 'script_type', 'addresses', 'addresses_file', 'address', 'network',
            'confirmed_addresses', 'label', 'ttl', 'esplora_url', 'storage_dir', 'assets_url', 'setup_page', 'check_on_request', 'texts',
            'lightning_address', 'bolt12_offer' ];
        foreach ( array_keys( $values ) as $key ) {
            if ( ! in_array( $key, $known, true ) ) {
                throw new ConfigException( 'unknown configuration option: ' . preg_replace( '/[^a-z_]/i', '?', (string) $key ) );
            }
        }
        $this->label = (string) ( $values['label'] ?? 'Donation' );
        $ttl = $values['ttl'] ?? 60;
        if ( ! is_int( $ttl ) || $ttl < 10 || $ttl > 86400 ) {
            throw new ConfigException( 'ttl must be a whole number of seconds between 10 and 86400' );
        }
        $this->ttl = $ttl;
        $esplora = $values['esplora_url'] ?? null;
        if ( $esplora !== null && ( ! is_string( $esplora ) || ! preg_match( '#^https?://[^\s]+$#', $esplora ) ) ) {
            throw new ConfigException( 'esplora_url must be an http(s) URL' );
        }
        $this->esploraOverride = $esplora === null ? null : rtrim( $esplora, '/' );
        if ( $managed && ( isset( $values['storage_dir'] ) || isset( $values['assets_url'] ) ) ) {
            throw new ConfigException( 'storage_dir and assets_url cannot be set when the host supplies storage and assets' );
        }
        $this->storageDir = rtrim( (string) ( $values['storage_dir'] ?? $baseDir . '/storage' ), '/' );
        $this->assetsUrl = rtrim( (string) ( $values['assets_url'] ?? '/bitcoin-donations' ), '/' );
        $this->setupPage = isset( $values['setup_page'] ) ? (bool) $values['setup_page'] : null;
        $this->checkOnRequest = (bool) ( $values['check_on_request'] ?? true );
        $texts = $values['texts'] ?? [];
        $this->texts = array_map( 'strval', array_filter(
            array_intersect_key( is_array( $texts ) ? $texts : [], array_flip( self::TEXT_KEYS ) ),
            static fn ( $text ) => is_scalar( $text ) && (string) $text !== ''
        ) );
        $confirmed = $values['confirmed_addresses'] ?? [];
        if ( ! is_array( $confirmed ) ) {
            throw new ConfigException( 'confirmed_addresses must be a list' );
        }
        $this->confirmedAddresses = array_values( array_map( static fn ( $a ) => trim( (string) $a ), $confirmed ) );
    }

    /** Loads a config array from a PHP file that returns an array. */
    public static function fromFile( string $path ): self
    {
        if ( ! is_file( $path ) ) {
            throw new ConfigException( 'configuration file not found' );
        }
        $values = ( static function ( string $file ) {
            return require $file;
        } )( $path );
        if ( ! is_array( $values ) ) {
            throw new ConfigException( 'configuration file must return an array' );
        }
        return new self( $values, dirname( $path ) );
    }

    /**
     * The payment description to show under the dialog title: the label exactly as the owner set it, or null when
     * none was set (the built-in default "Donation" is generic and is not shown, only sent with the on-chain request).
     */
    public function shownLabel(): ?string
    {
        $label = trim( (string) ( $this->values['label'] ?? '' ) );
        return $label === '' ? null : $label;
    }

    public function network(): Network
    {
        $this->ensureBuilt();
        return $this->network;
    }

    /** Whether the single fixed address mode is used: the address never moves and no payment check ever runs. */
    public function isFixed(): bool
    {
        return isset( $this->values['address'] );
    }

    /** Whether there is no on-chain input at all, only Lightning entries (no addresses, no payment check). */
    public function isLightningOnly(): bool
    {
        foreach ( self::ONCHAIN_INPUTS as $key ) {
            if ( isset( $this->values[ $key ] ) ) {
                return false;
            }
        }
        return trim( (string) ( $this->values['lightning_address'] ?? '' ) ) !== '' || trim( (string) ( $this->values['bolt12_offer'] ?? '' ) ) !== '';
    }

    /** Whether the on-chain address moves on after a payment, which needs the payment-check service (rotating addresses). */
    public function checksPayments(): bool
    {
        return ! $this->isFixed() && ! $this->isLightningOnly();
    }

    public function esploraUrl(): string
    {
        return $this->esploraOverride ?? $this->network()->defaultEsploraUrl();
    }

    /**
     * Optional Lightning address (name@domain), validated; null when not configured. The check is lazy and separate
     * from the on-chain input: an invalid value never disables the on-chain part (see usableLightningAddress()).
     * @throws ConfigException
     */
    public function lightningAddress(): ?string
    {
        $address = trim( (string) ( $this->values['lightning_address'] ?? '' ) );
        return $address === '' ? null : Lightning::normalizeAddress( $address );
    }

    /**
     * Optional BOLT12 offer in lower case, validated; null when not configured. It is never fetched or resolved.
     * @throws ConfigException
     */
    public function bolt12Offer(): ?string
    {
        $offer = trim( (string) ( $this->values['bolt12_offer'] ?? '' ) );
        return $offer === '' ? null : Lightning::normalizeOffer( $offer );
    }

    /** Human-readable description of the script type and path in use. */
    public function description(): string
    {
        $this->ensureBuilt();
        return $this->description;
    }

    /** @throws ConfigException also in Lightning-only mode, where there is no on-chain source */
    public function source(): AddressSource
    {
        $this->ensureBuilt();
        return $this->source ?? throw new ConfigException( 'no on-chain input is configured (Lightning-only mode)' );
    }

    private function ensureBuilt(): void
    {
        if ( $this->network === null ) {
            $this->build();
        }
    }

    /**
     * The first addresses the owner must compare with the wallet (fewer for a short list). Only the on-chain
     * addresses are confirmed; Lightning entries are shown as soon as they are valid.
     * @return string[] empty in Lightning-only mode
     */
    public function confirmationAddresses(): array
    {
        if ( $this->isLightningOnly() ) {
            $this->ensureBuilt(); // an invalid Lightning entry is an error here
            return [];
        }
        $source = $this->source();
        $out = [];
        for ( $i = 0, $count = $this->confirmCount(); $i < $count; $i++ ) {
            $out[] = (string) $source->addressAt( $i );
        }
        return $out;
    }

    /**
     * Fingerprint of the network and the addresses to confirm. A form that carries it can tell whether either changed
     * meanwhile (testnet4 and signet derive identical addresses, so the addresses alone could not tell).
     */
    public function confirmationDigest(): string
    {
        return hash( 'sha256', $this->network()->name . "\n" . implode( "\n", $this->confirmationAddresses() ) );
    }

    /**
     * What the owner still has to confirm: ['onchain'] (the first addresses) or nothing.
     * @return string[]
     */
    public function unconfirmedParts(): array
    {
        return $this->isConfirmed() ? [] : [ 'onchain' ];
    }

    /**
     * Checks what the owner typed against the first addresses: the last CONFIRM_SUFFIX_LENGTH characters of the last of
     * them (exact for base58, any case for bech32). A blank value is skipped; nothing is checked once confirmed.
     *
     * @param array<string, string> $typed part => typed text
     * @return array{matched: string[], wrong: string[]}
     */
    public function matchConfirmation( array $typed ): array
    {
        $out = [ 'matched' => [], 'wrong' => [] ];
        $text = trim( (string) ( $typed['onchain'] ?? '' ) );
        if ( $this->unconfirmedParts() !== [] && $text !== '' ) {
            $out[ $this->suffixMatches( $text ) ? 'matched' : 'wrong' ][] = 'onchain';
        }
        return $out;
    }

    /**
     * Applies what the owner typed: a wrong value refuses, a blank one is invalid.
     *
     * @param array<string, string> $typed part => typed text
     * @return array{status: 'confirmed'|'invalid'|'mismatch', entries: string[]}
     *         entries: the confirmed_addresses list to store (empty unless confirmed)
     */
    public function confirmTyped( array $typed ): array
    {
        $result = $this->matchConfirmation( $typed );
        if ( $result['wrong'] !== [] ) {
            return [ 'status' => 'mismatch', 'entries' => [] ];
        }
        if ( $result['matched'] === [] ) {
            return [ 'status' => 'invalid', 'entries' => [] ];
        }
        return [ 'status' => 'confirmed', 'entries' => $this->confirmationAddresses() ];
    }

    private function suffixMatches( string $text ): bool
    {
        $length = self::CONFIRM_SUFFIX_LENGTH;
        $addresses = $this->confirmationAddresses();
        $target = (string) end( $addresses );
        if ( strlen( $text ) !== $length ) {
            return false;
        }
        $insensitive = preg_match( '/^(bc|tb)1/i', $target ) === 1;
        return $insensitive ? strtolower( $text ) === strtolower( substr( $target, -$length ) ) : $text === substr( $target, -$length );
    }

    /**
     * The first problem in the optional Lightning entries (a technical message without the value), or null.
     * The on-chain part does not depend on them.
     */
    public function lightningProblem(): ?string
    {
        try {
            $this->lightningAddress();
            $this->bolt12Offer();
        } catch ( ConfigException $e ) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * Whether public/setup.php may answer. Unless the owner decided, it is open while the on-chain
     * addresses are unconfirmed and off once they are confirmed;
     * diagnostics stay with `bin/bitcoin-donations setup`.
     */
    public function setupPageEnabled(): bool
    {
        if ( $this->setupPage !== null ) {
            return $this->setupPage;
        }
        try {
            return $this->unconfirmedParts() !== [];
        } catch ( ConfigException $e ) {
            return true;
        }
    }

    /** Owner confirmed the first addresses (works for every input kind, including lists; nothing to confirm in Lightning-only mode). */
    public function isConfirmed(): bool
    {
        if ( $this->isLightningOnly() ) {
            return true;
        }
        $source = $this->source();
        $needed = $this->confirmCount();
        if ( count( $this->confirmedAddresses ) < $needed ) {
            return false;
        }
        for ( $i = 0; $i < $needed; $i++ ) {
            if ( $this->normalize( $this->confirmedAddresses[ $i ] ) !== $this->normalize( (string) $source->addressAt( $i ) ) ) {
                return false;
            }
        }
        return true;
    }

    /** The Lightning address when it is valid; an invalid one counts as not configured, so it cannot hide the on-chain widget. */
    public function usableLightningAddress(): ?string
    {
        return $this->lenient( fn () => $this->lightningAddress() );
    }

    /** The BOLT12 offer when it is valid; the same rule as for the address, independent of the other Lightning entry. */
    public function usableBolt12Offer(): ?string
    {
        return $this->lenient( fn () => $this->bolt12Offer() );
    }

    private function lenient( callable $read ): ?string
    {
        try {
            return $read();
        } catch ( ConfigException $e ) {
            return null;
        }
    }

    /** How many leading entries of confirmed_addresses are on-chain addresses (fewer for a short list). */
    private function confirmCount(): int
    {
        if ( $this->isLightningOnly() ) {
            return 0;
        }
        return min( self::CONFIRM_COUNT, $this->source()->count() ?? self::CONFIRM_COUNT );
    }

    /**
     * Whether a bare xpub/tpub without script_type was read as Native SegWit (wpkh), the default of common wallets.
     * Only meaningful after the source was built; setup shows it so the owner can compare the first addresses.
     */
    public function scriptTypeAssumed(): bool
    {
        $this->ensureBuilt();
        return $this->scriptTypeAssumed;
    }

    private function normalize( string $address ): string
    {
        $info = AddressCodec::decode( $address );
        return $info === null ? $address : $info['canonical'];
    }

    private function build(): void
    {
        $v = $this->values;
        $inputs = array_filter( self::ONCHAIN_INPUTS, static fn ( $k ) => isset( $v[ $k ] ) );
        if ( count( $inputs ) > 1 || ( $inputs === [] && ! $this->isLightningOnly() ) ) {
            throw new ConfigException( 'provide exactly one of: descriptor, wallet_file, xpub, addresses, addresses_file, address (or only lightning_address and/or bolt12_offer)' );
        }
        $declared = isset( $v['network'] ) ? Network::fromName( (string) $v['network'] ) : null;
        if ( isset( $v['script_type'] ) && ! isset( $v['xpub'] ) ) {
            throw new ConfigException( 'script_type is only allowed together with a bare xpub/tpub' );
        }
        if ( $inputs === [] ) {
            $this->buildLightningOnly( $declared );
            return;
        }

        $input = reset( $inputs );
        if ( $input === 'address' ) {
            if ( ! is_string( $v['address'] ) ) {
                throw new ConfigException( 'address must be a single bitcoin address' );
            }
            $this->buildList( [ $v['address'] ], $declared );
            $this->description = 'one fixed address (never changes, no payment check)';
            return;
        }

        if ( $input === 'addresses' || $input === 'addresses_file' ) {
            $this->buildList( $input === 'addresses' ? $v['addresses'] : $this->readFile( (string) $v['addresses_file'] ), $declared );
            return;
        }

        $descriptor = $this->descriptorFromInput( $input, $declared );
        $network = $declared ?? $this->defaultNetwork( $descriptor->family );
        if ( $network->family() !== $descriptor->family ) {
            throw new ConfigException( 'network does not match the keys of the descriptor' );
        }
        $this->network = $network;
        $this->source = new DescriptorSource( $descriptor, $network );
        $this->description = $descriptor->describe();
    }

    /** Without an on-chain part the Lightning entries are the whole configuration, so an invalid one is an error here. */
    private function buildLightningOnly( ?Network $declared ): void
    {
        $this->lightningAddress();
        $this->bolt12Offer();
        $this->network = $declared ?? Network::fromName( Network::MAINNET );
        $this->description = 'Lightning only (no on-chain address)';
    }

    private function descriptorFromInput( string $input, ?Network $declared ): Descriptor
    {
        $v = $this->values;
        if ( $input === 'xpub' ) {
            return $this->descriptorFromBareKey( (string) $v['xpub'], isset( $v['script_type'] ) ? (string) $v['script_type'] : null );
        }
        $text = $input === 'descriptor' ? (string) $v['descriptor'] : $this->readFile( (string) $v['wallet_file'] );
        $imported = WalletFileImporter::import( $text );
        if ( $imported['kind'] === 'key' ) {
            return $this->descriptorFromBareKey( $imported['key'], null );
        }
        $descriptor = Descriptor::parse( $imported['descriptor'] );
        if ( $imported['firstAddress'] !== null ) {
            WalletFileImporter::verifyFirstAddress( $descriptor, $imported['firstAddress'], $imported['bareWildcard'] ?? false );
        }
        return $descriptor;
    }

    private function descriptorFromBareKey( string $text, ?string $scriptType ): Descriptor
    {
        $key = ExtendedPublicKey::parse( trim( $text ) );
        if ( $key->multisigOnly ) {
            throw new ConfigException( 'a multisig-only key prefix (Ypub/Zpub/Upub/Vpub) needs a wallet file or descriptor' );
        }
        if ( $key->scriptHint !== null ) {
            if ( $scriptType !== null ) {
                throw new ConfigException( 'script_type must not be set for ypub/zpub/upub/vpub keys (the prefix decides)' );
            }
            $type = $key->scriptHint;
        } else {
            if ( $scriptType !== null && ! in_array( $scriptType, [ 'pkh', 'wpkh', 'sh-wpkh', 'tr' ], true ) ) {
                throw new ConfigException( 'script_type must be one of: pkh, wpkh, sh-wpkh, tr' );
            }
            $this->scriptTypeAssumed = $scriptType === null;
            $type = $scriptType ?? 'wpkh';
        }
        $expr = $key->toPlainString() . '/0/*';
        return Descriptor::parse( match ( $type ) {
            'sh-wpkh' => "sh(wpkh($expr))",
            default => "$type($expr)",
        } );
    }

    private function buildList( array|string $addresses, ?Network $declared ): void
    {
        $list = is_array( $addresses ) ? $addresses : ListSource::parseLines( $addresses );
        $first = $list === [] ? null : AddressCodec::decode( trim( (string) reset( $list ) ) );
        if ( $first === null ) {
            throw new ConfigException( 'address list is empty or its first entry is not a valid address' );
        }
        $network = $declared ?? $this->defaultNetwork( $first['family'] );
        $this->source = new ListSource( $list, $network );
        $this->network = $network;
        $this->description = 'list of ' . $this->source->count() . ' pre-generated addresses';
    }

    private function defaultNetwork( string $family ): Network
    {
        if ( $family === 'mainnet' ) {
            return Network::fromName( Network::MAINNET );
        }
        throw new ConfigException( 'test-network input: set network to testnet4 or signet' );
    }

    private function readFile( string $path ): string
    {
        $text = is_file( $path ) ? @file_get_contents( $path, false, null, 0, 1048576 ) : false;
        if ( $text === false ) {
            throw new ConfigException( 'cannot read the configured input file' );
        }
        return $text;
    }
}
