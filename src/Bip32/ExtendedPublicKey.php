<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Bip32;

use BitcoinDonations\ConfigException;
use BitcoinDonations\Crypto\Secp256k1;
use BitcoinDonations\Encoding\Base58Check;
use BitcoinDonations\Encoding\Hash;

/** BIP32 extended public key: parsing (incl. SLIP-132 prefixes) and non-hardened child derivation. */
final class ExtendedPublicKey
{
    /** version => [ family, script hint (single-sig or multisig), multisig-only flag ] */
    private const PUBLIC_VERSIONS = [
        0x0488b21e => [ 'mainnet', null, false ],        // xpub
        0x049d7cb2 => [ 'mainnet', 'sh-wpkh', false ],   // ypub
        0x04b24746 => [ 'mainnet', 'wpkh', false ],      // zpub
        0x0295b43f => [ 'mainnet', 'sh-wsh', true ],     // Ypub
        0x02aa7ed3 => [ 'mainnet', 'wsh', true ],        // Zpub
        0x043587cf => [ 'test', null, false ],           // tpub
        0x044a5262 => [ 'test', 'sh-wpkh', false ],      // upub
        0x045f1cf6 => [ 'test', 'wpkh', false ],         // vpub
        0x024289ef => [ 'test', 'sh-wsh', true ],        // Upub
        0x02575483 => [ 'test', 'wsh', true ],           // Vpub
    ];

    private const PRIVATE_VERSIONS = [
        0x0488ade4, 0x049d7878, 0x04b2430c, 0x0295b005, 0x02aa7a99,
        0x04358394, 0x044a4e28, 0x045f18bc, 0x024285b5, 0x02575048,
    ];

    /**
     * @param array{0: \GMP, 1: \GMP} $point
     */
    private function __construct(
        public readonly array $point,
        public readonly string $chainCode,
        public readonly string $family,
        public readonly ?string $scriptHint,
        public readonly bool $multisigOnly,
        private readonly string $payload
    ) {
    }

    /** True when the text looks like an extended private key (never accepted). */
    public static function looksPrivate( string $text ): bool
    {
        return (bool) preg_match( '/^[xyztuvYZUV]prv[1-9A-HJ-NP-Za-km-z]{100,}$/', $text );
    }

    public static function parse( string $text ): self
    {
        if ( self::looksPrivate( $text ) ) {
            throw new ConfigException( 'private keys are never accepted; provide public keys only' );
        }
        $payload = Base58Check::decode( $text );
        if ( $payload === null || strlen( $payload ) !== 78 ) {
            throw new ConfigException( 'extended public key is malformed (bad length or checksum)' );
        }
        $version = unpack( 'N', $payload )[1];
        if ( in_array( $version, self::PRIVATE_VERSIONS, true ) ) {
            throw new ConfigException( 'private keys are never accepted; provide public keys only' );
        }
        if ( ! isset( self::PUBLIC_VERSIONS[ $version ] ) ) {
            throw new ConfigException( 'unknown extended key version prefix' );
        }
        [ $family, $hint, $multisig ] = self::PUBLIC_VERSIONS[ $version ];
        $chain = substr( $payload, 13, 32 );
        $point = Secp256k1::decompress( substr( $payload, 45, 33 ) );
        return new self( $point, $chain, $family, $hint, $multisig, $payload );
    }

    /** Re-encodes with the plain xpub (mainnet) or tpub (test) version. */
    public function toPlainString(): string
    {
        $version = $this->family === 'mainnet' ? "\x04\x88\xb2\x1e" : "\x04\x35\x87\xcf";
        return Base58Check::encode( $version . substr( $this->payload, 4 ) );
    }

    public function compressedKey(): string
    {
        return Secp256k1::compress( $this->point );
    }

    /** CKDpub for a non-hardened index. */
    public function derive( int $index ): self
    {
        if ( $index < 0 || $index >= 0x80000000 ) {
            throw new ConfigException( 'hardened derivation is impossible from a public key' );
        }
        $i = Hash::hmacSha512( $this->chainCode, $this->compressedKey() . pack( 'N', $index ) );
        $il = gmp_import( substr( $i, 0, 32 ) );
        if ( $il >= Secp256k1::order() ) {
            throw new ConfigException( 'invalid derived key (IL >= n)' );
        }
        $child = $il == 0 ? $this->point : Secp256k1::mulGPlus( $il, $this->point );
        return new self( $child, substr( $i, 32 ), $this->family, $this->scriptHint, $this->multisigOnly, $this->payload );
    }
}
