<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Descriptor;

use BitcoinDonations\Address\AddressCodec;
use BitcoinDonations\ConfigException;
use BitcoinDonations\Encoding\Hash;
use BitcoinDonations\Network;

/**
 * A parsed output descriptor (supported subset, receive branch only).
 * Supported: pkh, wpkh, sh(wpkh), tr(KEY), wsh(multi|sortedmulti), sh(wsh(multi|sortedmulti)).
 */
final class Descriptor
{
    private const PRIVATE_LOOKING = '/(?:^|[(,\[\]\/])(?:[xyztuvYZUV]prv|[5KLc9][1-9A-HJ-NP-Za-km-z]{50,51}(?![1-9A-HJ-NP-Za-km-z]))/';

    /** A whole word that is an extended private key (xprv and variants, even a damaged one) or a WIF key; see containsPrivateKey(). */
    private const PRIVATE_TOKEN = '/^(?:[xyztuvYZUV]prv[1-9A-HJ-NP-Za-km-z]{20,}|[5KLc9][1-9A-HJ-NP-Za-km-z]{50,51})$/';

    /**
     * @param KeyExpression[] $keys
     */
    private function __construct(
        public readonly string $type,
        public readonly array $keys,
        public readonly ?int $threshold,
        public readonly bool $sorted,
        public readonly string $family,
        public readonly string $normalized
    ) {
    }

    /**
     * Whether free text (a descriptor, a wallet file, a pasted note) contains an extended private key (xprv and the
     * SLIP-132 variants) or a WIF private key, so a caller can refuse to store it. Seed words and raw hex keys cannot be
     * recognised reliably and are not detected. The text is cut into alphanumeric words and each whole word is tested,
     * so a piece of a longer hex or bech32 string (a public key, an address, a BOLT12 offer) is never mistaken for a
     * key. Never throws; the text is not changed or logged.
     */
    public static function containsPrivateKey( string $text ): bool
    {
        foreach ( preg_split( '/[^A-Za-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $token ) {
            if ( preg_match( self::PRIVATE_TOKEN, $token ) === 1 ) {
                return true;
            }
        }
        return false;
    }

    /** Parses descriptor text with an optional checksum. Throws ConfigException with a key-free message. */
    public static function parse( string $text ): self
    {
        [ $body ] = Checksum::split( $text );
        $body = preg_replace( '/\s+/', '', $body ) ?? '';
        if ( $body === '' ) {
            throw new ConfigException( 'descriptor is empty' );
        }
        if ( preg_match( self::PRIVATE_LOOKING, $body ) === 1 ) {
            throw new ConfigException( 'private keys are never accepted; provide public keys only' );
        }

        $type = null;
        $inner = null;
        $multi = null;
        if ( preg_match( '/^pkh\((.+)\)$/', $body, $m ) ) {
            [ $type, $inner ] = [ 'pkh', $m[1] ];
        } elseif ( preg_match( '/^wpkh\((.+)\)$/', $body, $m ) ) {
            [ $type, $inner ] = [ 'wpkh', $m[1] ];
        } elseif ( preg_match( '/^sh\(wpkh\((.+)\)\)$/', $body, $m ) ) {
            [ $type, $inner ] = [ 'sh-wpkh', $m[1] ];
        } elseif ( preg_match( '/^tr\(([^,()]+)\)$/', $body, $m ) ) {
            [ $type, $inner ] = [ 'tr', $m[1] ];
        } elseif ( preg_match( '/^tr\(/', $body ) ) {
            throw new ConfigException( 'taproot descriptors with script trees are not supported (key-path only)' );
        } elseif ( preg_match( '/^wsh\((multi|sortedmulti)\((.+)\)\)$/', $body, $m ) ) {
            [ $type, $multi ] = [ 'wsh', $m ];
        } elseif ( preg_match( '/^sh\(wsh\((multi|sortedmulti)\((.+)\)\)\)$/', $body, $m ) ) {
            [ $type, $multi ] = [ 'sh-wsh', $m ];
        } elseif ( preg_match( '/^sh\((multi|sortedmulti)\(/', $body ) ) {
            throw new ConfigException( 'legacy multisig without SegWit is not supported' );
        } elseif ( preg_match( '/^(addr|raw|combo|rawtr|pk|multi_a|sortedmulti_a)\(/', $body ) ) {
            throw new ConfigException( 'this descriptor type is not supported (a single fixed address or script)' );
        } else {
            throw new ConfigException( 'unsupported descriptor (miniscript and other forms are not supported)' );
        }

        $keys = [];
        $threshold = null;
        if ( $multi !== null ) {
            $args = explode( ',', $multi[2] );
            $first = (string) array_shift( $args );
            $threshold = preg_match( '/^[1-9][0-9]?$/', $first ) === 1 ? (int) $first : 0;
            if ( $threshold < 1 || $threshold > count( $args ) || count( $args ) > 20 ) {
                throw new ConfigException( 'multisig threshold or key count is out of range' );
            }
            foreach ( $args as $arg ) {
                $keys[] = KeyExpression::parse( $arg );
            }
        } else {
            $keys[] = KeyExpression::parse( $inner );
        }
        $sorted = $multi !== null && $multi[1] === 'sortedmulti';

        $family = $keys[0]->key->family;
        $multipath = $keys[0]->multipath;
        $changeCount = 0;
        foreach ( $keys as $key ) {
            if ( $key->key->family !== $family ) {
                throw new ConfigException( 'keys mix mainnet and test network encodings' );
            }
            if ( $key->multipath !== $multipath ) {
                throw new ConfigException( 'keys mix multipath and single-path forms' );
            }
            $changeCount += $key->looksLikeChange() ? 1 : 0;
        }
        if ( $changeCount > 0 && $changeCount < count( $keys ) ) {
            throw new ConfigException( 'keys mix receive and change branches' );
        }
        if ( $changeCount === count( $keys ) ) {
            throw new ConfigException( 'descriptor points at the change branch; provide the receive branch' );
        }
        return new self( $type, $keys, $threshold, $sorted, $family, $body );
    }

    public function addressAt( int $index, Network $network ): string
    {
        if ( $network->family() !== $this->family ) {
            throw new ConfigException( 'network does not match the keys of the descriptor' );
        }
        $pubkeys = array_map( static fn ( KeyExpression $k ): string => $k->publicKeyAt( $index ), $this->keys );
        switch ( $this->type ) {
            case 'pkh':
                return AddressCodec::encodeP2pkh( Hash::hash160( $pubkeys[0] ), $network );
            case 'wpkh':
                return AddressCodec::encodeWitness( 0, Hash::hash160( $pubkeys[0] ), $network );
            case 'sh-wpkh':
                return AddressCodec::encodeP2sh( Hash::hash160( "\x00\x14" . Hash::hash160( $pubkeys[0] ) ), $network );
            case 'tr':
                return AddressCodec::encodeWitness( 1, ScriptBuilder::taprootOutputKey( $pubkeys[0] ), $network );
        }
        $script = ScriptBuilder::multisig( $this->threshold, $pubkeys, $this->sorted );
        $witnessProgram = Hash::sha256( $script );
        if ( $this->type === 'wsh' ) {
            return AddressCodec::encodeWitness( 0, $witnessProgram, $network );
        }
        return AddressCodec::encodeP2sh( Hash::hash160( "\x00\x20" . $witnessProgram ), $network );
    }

    /** Human-readable description of the script type and derivation (for the setup output). */
    public function describe(): string
    {
        $labels = [
            'pkh' => 'legacy P2PKH (1...)',
            'wpkh' => 'native SegWit P2WPKH (bc1q...)',
            'sh-wpkh' => 'wrapped SegWit P2SH-P2WPKH (3...)',
            'tr' => 'Taproot P2TR key path (bc1p...)',
            'wsh' => 'native SegWit multisig P2WSH',
            'sh-wsh' => 'wrapped SegWit multisig P2SH-P2WSH (3...)',
        ];
        $text = $labels[ $this->type ];
        if ( $this->threshold !== null ) {
            $text .= sprintf( ', %d-of-%d%s', $this->threshold, count( $this->keys ), $this->sorted ? ' (sorted keys)' : ' (fixed key order)' );
        }
        $steps = $this->keys[0]->path;
        $path = 'xpub' . ( $steps === [] ? '' : '/' . implode( '/', $steps ) ) . ( $this->keys[0]->multipath ? '/0' : '' ) . '/<index>';
        return $text . '; receive branch ' . $path;
    }
}
