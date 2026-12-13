<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Import;

use BitcoinDonations\Address\AddressCodec;
use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\ConfigException;
use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Network;

/**
 * Turns pasted wallet material into either a descriptor or a bare extended key.
 * Autodetects: BSMS 1.0, Coldcard/Sparrow multisig text, listdescriptors JSON, descriptor text, bare key.
 */
final class WalletFileImporter
{
    /**
     * @return array{kind: string, descriptor: ?string, key: ?string, firstAddress: ?string}
     *         kind is one of bsms, multisig-text, json, descriptor, key
     */
    public static function import( string $text ): array
    {
        $text = trim( str_replace( "\xEF\xBB\xBF", '', $text ) );
        if ( $text === '' ) {
            throw new ConfigException( 'wallet input is empty' );
        }
        if ( strncmp( $text, 'BSMS', 4 ) === 0 ) {
            return self::fromBsms( $text );
        }
        if ( preg_match( '/^[0-9a-fA-F]{40,}$/', $text ) === 1 ) {
            throw new ConfigException( 'this looks like an encrypted BSMS file; decrypt it in the wallet first and use the plain file' );
        }
        if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text ) === 1 ) {
            throw new ConfigException( 'input is not text (an encrypted BSMS file must be decrypted in the wallet first)' );
        }
        if ( $text[0] === '{' || $text[0] === '[' && ! preg_match( '/^\[[0-9a-fA-F]{8}[\/\]]/', $text ) ) {
            return self::fromJson( $text );
        }
        if ( preg_match( '/^Policy\s*:/mi', $text ) ) {
            return [ 'kind' => 'multisig-text', 'descriptor' => self::fromMultisigText( $text ), 'key' => null, 'firstAddress' => null ];
        }
        return self::fromDescriptorText( $text );
    }

    private static function fromDescriptorText( string $text ): array
    {
        $lines = [];
        foreach ( preg_split( '/\R/', $text ) as $line ) {
            $line = trim( $line );
            if ( $line !== '' && $line[0] !== '#' ) {
                $lines[] = $line;
            }
        }
        if ( count( $lines ) === 1 && strpos( $lines[0], '(' ) === false ) {
            if ( preg_match( '#[\[/]#', $lines[0] ) === 1 ) {
                throw new ConfigException( 'a key with an origin or path must be wrapped in a descriptor such as wpkh(...)' );
            }
            return [ 'kind' => 'key', 'descriptor' => null, 'key' => $lines[0], 'firstAddress' => null ];
        }
        $usable = [];
        $firstError = null;
        foreach ( $lines as $line ) {
            try {
                Descriptor::parse( $line );
                $usable[] = $line;
            } catch ( ConfigException $e ) {
                $firstError ??= $e;
            }
        }
        if ( count( $usable ) > 1 ) {
            throw new ConfigException( 'input contains several usable descriptors; provide exactly one' );
        }
        if ( $usable === [] ) {
            throw $firstError ?? new ConfigException( 'no descriptor found in the input' );
        }
        return [ 'kind' => 'descriptor', 'descriptor' => $usable[0], 'key' => null, 'firstAddress' => null ];
    }

    private static function fromJson( string $text ): array
    {
        $data = json_decode( $text, true );
        if ( ! is_array( $data ) ) {
            throw new ConfigException( 'input looks like JSON but cannot be parsed' );
        }
        $entries = $data['descriptors'] ?? $data;
        if ( ! is_array( $entries ) || ! array_is_list( $entries ) ) {
            throw new ConfigException( 'JSON does not contain a descriptor list' );
        }
        $external = [];
        $sawInternal = false;
        foreach ( $entries as $entry ) {
            if ( ! is_array( $entry ) || ! isset( $entry['desc'] ) || ! is_string( $entry['desc'] ) ) {
                continue;
            }
            if ( ( $entry['internal'] ?? false ) === true ) {
                $sawInternal = true;
                continue;
            }
            $external[] = $entry['desc'];
        }
        if ( $external === [] ) {
            throw new ConfigException( $sawInternal
                ? 'JSON only contains change (internal) descriptors; provide the receive descriptor'
                : 'JSON contains no descriptor' );
        }
        if ( count( $external ) > 1 ) {
            throw new ConfigException( 'JSON contains several receive descriptors; paste only the one you want' );
        }
        return [ 'kind' => 'json', 'descriptor' => $external[0], 'key' => null, 'firstAddress' => null ];
    }

    private static function fromBsms( string $text ): array
    {
        $lines = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $text ) ), static fn ( $l ) => $l !== '' ) );
        if ( ( $lines[0] ?? '' ) !== 'BSMS 1.0' || count( $lines ) < 4 ) {
            throw new ConfigException( 'unsupported or incomplete BSMS file (only BSMS 1.0 is supported)' );
        }
        $descriptor = $lines[1];
        $restrictions = $lines[2];
        if ( strcasecmp( $restrictions, 'No path restrictions' ) !== 0 ) {
            $allowed = array_map( 'trim', explode( ',', $restrictions ) );
            if ( ! in_array( '/0/*', $allowed, true ) ) {
                throw new ConfigException( 'BSMS path restrictions do not include the receive branch /0/*' );
            }
        }
        return [ 'kind' => 'bsms', 'descriptor' => $descriptor, 'key' => null, 'firstAddress' => $lines[3] ];
    }

    private static function fromMultisigText( string $text ): string
    {
        $threshold = null;
        $format = 'P2WSH';
        $derivation = null;
        $keys = [];
        foreach ( preg_split( '/\R/', $text ) as $line ) {
            $line = trim( $line );
            if ( $line === '' || $line[0] === '#' ) {
                continue;
            }
            if ( ! preg_match( '/^([^:]+):\s*(.*)$/', $line, $m ) ) {
                continue;
            }
            $label = trim( $m[1] );
            $value = trim( $m[2] );
            if ( strcasecmp( $label, 'Policy' ) === 0 ) {
                if ( ! preg_match( '/^(\d+)\s+of\s+(\d+)$/i', $value, $p ) ) {
                    throw new ConfigException( 'multisig file: cannot read the policy line' );
                }
                $threshold = (int) $p[1];
            } elseif ( strcasecmp( $label, 'Format' ) === 0 ) {
                $format = strtoupper( $value );
            } elseif ( strcasecmp( $label, 'Derivation' ) === 0 ) {
                $derivation = $value;
            } elseif ( preg_match( '/^[0-9a-fA-F]{8}$/', $label ) ) {
                $keys[] = [ 'fp' => strtolower( $label ), 'key' => $value, 'derivation' => $derivation ];
            }
        }
        if ( $threshold === null || $keys === [] ) {
            throw new ConfigException( 'multisig file: policy or keys are missing' );
        }
        if ( $threshold > count( $keys ) ) {
            throw new ConfigException( 'multisig file: threshold is larger than the number of keys' );
        }
        $wrapper = match ( $format ) {
            'P2WSH' => 'wsh(%s)',
            'P2SH-P2WSH', 'P2WSH-P2SH' => 'sh(wsh(%s))',
            default => throw new ConfigException( 'multisig file: only P2WSH and P2SH-P2WSH formats are supported' ),
        };
        $parts = [];
        foreach ( $keys as $entry ) {
            $xpub = ExtendedPublicKey::parse( $entry['key'] )->toPlainString();
            $origin = '';
            if ( $entry['derivation'] !== null && preg_match( "#^m((?:/[0-9]+['hH]?)*)$#", $entry['derivation'], $d ) ) {
                $origin = '[' . $entry['fp'] . $d[1] . ']';
            } elseif ( $entry['derivation'] !== null ) {
                throw new ConfigException( 'multisig file: cannot read a derivation path' );
            }
            $parts[] = $origin . $xpub . '/0/*';
        }
        return sprintf( $wrapper, 'sortedmulti(' . $threshold . ',' . implode( ',', $parts ) . ')' );
    }

    /** Checks the BSMS first address against our own derivation. */
    public static function verifyFirstAddress( Descriptor $descriptor, string $expected ): void
    {
        $network = Network::fromName( $descriptor->family === 'mainnet' ? Network::MAINNET : Network::SIGNET );
        $derived = $descriptor->addressAt( 0, $network );
        $canonical = AddressCodec::decode( trim( $expected ) )['canonical'] ?? null;
        if ( $canonical !== $derived ) {
            throw new ConfigException( 'the first address in the BSMS file does not match the address derived from its descriptor' );
        }
    }
}
