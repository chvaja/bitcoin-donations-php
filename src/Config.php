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
 * Validated owner configuration. Exactly one wallet input is allowed:
 * descriptor (any pasted wallet text), wallet_file, xpub (+ script_type), addresses or addresses_file.
 */
final class Config
{
    public const CONFIRM_COUNT = 3;

    /** Distance cap (K) from the last confirmed receive: the shown index never exceeds lastConfirmed + K - 1. */
    public const PUSH_LIMIT = 15;

    public readonly string $label;
    public readonly int $ttl;
    public readonly ?string $esploraOverride;
    public readonly string $storageDir;
    public readonly string $assetsUrl;
    public readonly bool $setupPage;
    /** @var array{title: string, copy: string, copied: string} */
    public readonly array $texts;
    /** @var string[] */
    public readonly array $confirmedAddresses;

    private ?AddressSource $source = null;
    private ?Network $network = null;
    private ?string $description = null;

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
        $known = [ 'descriptor', 'wallet_file', 'xpub', 'script_type', 'addresses', 'addresses_file', 'network',
            'confirmed_addresses', 'label', 'ttl', 'esplora_url', 'storage_dir', 'assets_url', 'setup_page', 'texts' ];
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
        $this->setupPage = (bool) ( $values['setup_page'] ?? true );
        $texts = $values['texts'] ?? [];
        $this->texts = [
            'title' => (string) ( $texts['title'] ?? 'Donate bitcoin' ),
            'copy' => (string) ( $texts['copy'] ?? 'Copy' ),
            'copied' => (string) ( $texts['copied'] ?? 'Copied' ),
        ];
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

    public function network(): Network
    {
        $this->source();
        return $this->network;
    }

    public function esploraUrl(): string
    {
        return $this->esploraOverride ?? $this->network()->defaultEsploraUrl();
    }

    /** Human-readable description of the script type and path in use. */
    public function description(): string
    {
        $this->source();
        return $this->description;
    }

    public function source(): AddressSource
    {
        if ( $this->source === null ) {
            $this->build();
        }
        return $this->source;
    }

    /**
     * The first addresses the owner must compare with the wallet (fewer for a short list).
     * @return string[]
     */
    public function confirmationAddresses(): array
    {
        $source = $this->source();
        $count = min( self::CONFIRM_COUNT, $source->count() ?? self::CONFIRM_COUNT );
        $out = [];
        for ( $i = 0; $i < $count; $i++ ) {
            $out[] = (string) $source->addressAt( $i );
        }
        return $out;
    }

    /** Owner confirmed the first addresses (works for every input kind, including lists). */
    public function isConfirmed(): bool
    {
        $source = $this->source();
        $needed = min( self::CONFIRM_COUNT, $source->count() ?? self::CONFIRM_COUNT );
        if ( count( $this->confirmedAddresses ) !== $needed ) {
            return false;
        }
        for ( $i = 0; $i < $needed; $i++ ) {
            if ( $this->normalize( $this->confirmedAddresses[ $i ] ) !== $this->normalize( (string) $source->addressAt( $i ) ) ) {
                return false;
            }
        }
        return true;
    }

    private function normalize( string $address ): string
    {
        $info = AddressCodec::decode( $address );
        return $info === null ? $address : $info['canonical'];
    }

    private function build(): void
    {
        $v = $this->values;
        $inputs = array_filter( [ 'descriptor', 'wallet_file', 'xpub', 'addresses', 'addresses_file' ], static fn ( $k ) => isset( $v[ $k ] ) );
        if ( count( $inputs ) !== 1 ) {
            throw new ConfigException( 'provide exactly one of: descriptor, wallet_file, xpub, addresses, addresses_file' );
        }
        $declared = isset( $v['network'] ) ? Network::fromName( (string) $v['network'] ) : null;
        if ( isset( $v['script_type'] ) && ! isset( $v['xpub'] ) ) {
            throw new ConfigException( 'script_type is only allowed together with a bare xpub/tpub' );
        }

        $input = reset( $inputs );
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
            WalletFileImporter::verifyFirstAddress( $descriptor, $imported['firstAddress'] );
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
            if ( ! in_array( $scriptType, [ 'pkh', 'wpkh', 'sh-wpkh', 'tr' ], true ) ) {
                throw new ConfigException( 'a bare xpub/tpub needs script_type: pkh, wpkh, sh-wpkh or tr' );
            }
            $type = $scriptType;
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
