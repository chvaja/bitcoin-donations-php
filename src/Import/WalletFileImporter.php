<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Import;

use BitcoinDonations\Address\AddressCodec;
use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\ConfigException;
use BitcoinDonations\Descriptor\Checksum;
use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Network;

/**
 * Turns pasted wallet material into either a descriptor or a bare extended key.
 * Autodetects: BSMS 1.0, Coldcard/Sparrow multisig text, listdescriptors JSON, descriptor text, bare key.
 */
final class WalletFileImporter
{
    /**
     * @return array{kind: string, descriptor: ?string, key: ?string, firstAddress: ?string, bareWildcard?: bool} bareWildcard: a bare /* in a BSMS file was read as /0/*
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
            if ( preg_match( '/^QklF[A-Za-z0-9+\/]{20,}={0,2}$/', $lines[0] ) === 1 ) {
                throw new ConfigException( 'this looks like an encrypted Electrum wallet file; it cannot be read. In Electrum use Wallet > Information and paste the master public key, or paste an output descriptor' );
            }
            if ( preg_match( '#[\[/]#', $lines[0] ) === 1 ) {
                throw new ConfigException( 'a key with an origin or path must be wrapped in a descriptor such as wpkh(...)' );
            }
            return [ 'kind' => 'key', 'descriptor' => null, 'key' => $lines[0], 'firstAddress' => null ];
        }
        $usable = [];
        $firstError = null;
        foreach ( $lines as $line ) {
            if ( strncasecmp( $line, 'addwallet ', 10 ) === 0 ) {
                throw new ConfigException( 'this looks like a Specter DIY wallet line (addwallet ...); paste only the descriptor from the wallet, not the whole line' );
            }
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
            foreach ( $lines as $line ) {
                if ( preg_match( '/^[A-Za-z][A-Za-z0-9 _-]{0,30}:\s*(?:pkh|wpkh|sh|wsh|tr)\(/', $line ) === 1 ) {
                    throw new ConfigException( 'a label stands in front of the descriptor (for example "Receive:"); remove the label and paste only the descriptor, which starts with wpkh(, pkh(, sh(, wsh( or tr(' );
                }
            }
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
            throw new ConfigException( self::unsupportedJsonHint( $data ) ?? 'JSON does not contain a descriptor list' );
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

    /**
     * Names the wallet whose export file this JSON most likely is, judged by its top-level keys only.
     * Returns null when no format is certain, so the caller keeps its generic message.
     */
    private static function unsupportedJsonHint( array $data ): ?string
    {
        $paste = 'paste an output descriptor or an xpub/zpub instead';
        $keys = array_map( 'strval', array_keys( $data ) );
        $has = static fn ( string ...$wanted ): bool => array_diff( $wanted, $keys ) === [];
        if ( $has( 'wallet_type' ) || $has( 'seed_version' ) ) {
            return 'this looks like an Electrum wallet file, which is not read; in Electrum use Wallet > Information and paste the master public key, or ' . $paste;
        }
        if ( $has( 'quorum', 'extendedPublicKeys' ) ) {
            return 'this looks like a Caravan configuration file, which is not read; export the output descriptor from Caravan or ' . $paste;
        }
        if ( $has( 'xfp' ) && ( $has( 'bip44' ) || $has( 'bip49' ) || $has( 'bip84' ) ) ) {
            return 'this looks like a Coldcard single-signature export file, which is not read; paste the _pub value (ypub or zpub) of the section you want to use, or its xpub together with script_type, or a descriptor (see "Where to find your descriptor or xpub" in docs/wallets.md)';
        }
        if ( $has( 'xfp' ) && $has( 'p2wsh' ) ) {
            return 'this looks like a Coldcard export file in JSON form, which is not read; export the wallet descriptor from the Coldcard or ' . $paste;
        }
        if ( $has( 'descriptor', 'label' ) && is_string( $data['descriptor'] ) ) {
            return 'this looks like a Specter wallet file, which is not read; open the wallet in Specter, copy its descriptor and paste that, or ' . $paste;
        }
        if ( $has( 'keystores', 'policyType' ) ) {
            return 'this looks like a Sparrow wallet file, which is not read; in Sparrow open Settings > Script Policy to copy the descriptor, or ' . $paste;
        }
        return null;
    }

    private static function fromBsms( string $text ): array
    {
        $lines = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $text ) ), static fn ( $l ) => $l !== '' ) );
        if ( ( $lines[0] ?? '' ) !== 'BSMS 1.0' || count( $lines ) < 4 ) {
            throw new ConfigException( 'unsupported or incomplete BSMS file (only BSMS 1.0 is supported)' );
        }
        $descriptor = $lines[1];
        if ( strpos( $descriptor, '*' ) === false ) {
            throw new ConfigException( 'the descriptor in this BSMS file has no /* wildcard, which usually means it describes one fixed address; that does not fit donations that move to the next address after each payment; export the wallet with keys ending in /* (a descriptor or BSMS file), or copy a list of receive addresses from the wallet (see "Where to find your descriptor or xpub" in docs/wallets.md)' );
        }
        $restrictions = $lines[2];
        if ( strcasecmp( $restrictions, 'No path restrictions' ) !== 0 ) {
            $allowed = array_map( 'trim', explode( ',', $restrictions ) );
            if ( ! in_array( '/0/*', $allowed, true ) ) {
                throw new ConfigException( 'BSMS path restrictions do not include the receive branch /0/*' );
            }
        }
        $read = self::withReceiveBranch( $descriptor );
        return [ 'kind' => 'bsms', 'descriptor' => $read, 'key' => null, 'firstAddress' => $lines[3], 'bareWildcard' => $read !== $descriptor ];
    }

    /**
     * Nunchuk writes account-level keys ending in a bare /* but its wallet uses the receive branch /0/*.
     * In a BSMS file a key directly followed by /* therefore means /0/*; the first address of the file is still verified.
     * Only xpub/tpub keys are rewritten; the /** form, a hardened wildcard (/*h, /*') and explicit paths stay as they are.
     * The original checksum is checked first; the rewritten text carries none.
     */
    private static function withReceiveBranch( string $descriptor ): string
    {
        [ $body ] = Checksum::split( $descriptor );
        $rewritten = preg_replace( '#([xt]pub[1-9A-HJ-NP-Za-km-z]{100,})/\*(?![*\'hH])#', '$1/0/*', $body );
        return $rewritten === null || $rewritten === $body ? $descriptor : $rewritten;
    }

    private static function fromMultisigText( string $text ): string
    {
        $threshold = null;
        $total = null;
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
                $total = (int) $p[2];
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
        if ( count( $keys ) !== $total ) {
            throw new ConfigException( 'multisig file: the number of keys does not match the policy line' );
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
    public static function verifyFirstAddress( Descriptor $descriptor, string $expected, bool $bareWildcardRead = false ): void
    {
        $network = Network::fromName( $descriptor->family === 'mainnet' ? Network::MAINNET : Network::SIGNET );
        $derived = $descriptor->addressAt( 0, $network );
        $canonical = AddressCodec::decode( trim( $expected ) )['canonical'] ?? null;
        if ( $canonical !== $derived ) {
            throw new ConfigException( 'the first address in the BSMS file does not match the address derived from its descriptor'
                . ( $bareWildcardRead ? '; the keys in this file end in a bare /*, which was read as /0/* and does not fit this wallet; export the file again with keys ending in /** or paste the wallet\'s output descriptor instead' : '' ) );
        }
    }
}
