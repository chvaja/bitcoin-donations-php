<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Descriptor;

use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\ConfigException;

/** One key of a descriptor: xpub, fixed non-hardened path, and a wildcard (single or <0;1> multipath). */
final class KeyExpression
{
    private ?ExtendedPublicKey $branchNode = null;

    /**
     * @param int[] $path non-hardened steps before the wildcard
     */
    private function __construct(
        public readonly ExtendedPublicKey $key,
        public readonly array $path,
        public readonly bool $multipath
    ) {
    }

    public static function parse( string $text ): self
    {
        $text = trim( $text );
        if ( $text !== '' && $text[0] === '[' ) {
            $close = strpos( $text, ']' );
            if ( $close === false || ! preg_match( '#^\[[0-9a-fA-F]{8}(/[0-9]+[\'hH]?)*\]$#', substr( $text, 0, $close + 1 ) ) ) {
                throw new ConfigException( 'malformed key origin' );
            }
            $text = substr( $text, $close + 1 );
        }
        $parts = explode( '/', $text );
        $xpub = array_shift( $parts );
        if ( $xpub === '' || $parts === [] ) {
            throw new ConfigException( 'key must end with a /* wildcard (a single fixed address is not supported)' );
        }
        $last = array_pop( $parts );
        $multipath = false;
        if ( $last === '**' ) {
            $multipath = true;
        } elseif ( $last === '*' ) {
            if ( $parts !== [] && $parts[ count( $parts ) - 1 ] === '<0;1>' ) {
                array_pop( $parts );
                $multipath = true;
            }
        } elseif ( preg_match( '/^\*[\'hH]$/', $last ) === 1 ) {
            throw new ConfigException( 'hardened derivation after an xpub is impossible' );
        } else {
            throw new ConfigException( 'key must end with a /* wildcard (a single fixed address is not supported)' );
        }
        $steps = [];
        foreach ( $parts as $step ) {
            if ( preg_match( '/^(0|[1-9][0-9]*)$/', $step ) !== 1 || strlen( $step ) > 10 || (int) $step >= 0x80000000 ) {
                if ( preg_match( '/^<[0-9;]*>$/', $step ) === 1 ) {
                    throw new ConfigException( 'multipath must be <0;1> directly followed by /*' );
                }
                if ( preg_match( '/^[0-9]+[\'hH]$/', $step ) === 1 ) {
                    throw new ConfigException( 'hardened derivation after an xpub is impossible' );
                }
                throw new ConfigException( 'unsupported derivation path step' );
            }
            $steps[] = (int) $step;
        }
        $key = ExtendedPublicKey::parse( $xpub );
        if ( $key->scriptHint !== null ) {
            throw new ConfigException( 'descriptor keys must use xpub/tpub encoding' );
        }
        return new self( $key, $steps, $multipath );
    }

    /** True when this is a single-path key whose last step is 1 (conventional change branch). */
    public function looksLikeChange(): bool
    {
        return ! $this->multipath && $this->path !== [] && $this->path[ count( $this->path ) - 1 ] === 1;
    }

    /** Compressed public key of the receive-branch address key at $index (shares the node before the index). */
    public function publicKeyAt( int $index ): string
    {
        if ( $this->branchNode === null ) {
            $node = $this->key;
            foreach ( $this->path as $step ) {
                $node = $node->derive( $step );
            }
            if ( $this->multipath ) {
                $node = $node->derive( 0 );
            }
            $this->branchNode = $node;
        }
        return $this->branchNode->derive( $index )->compressedKey();
    }
}
