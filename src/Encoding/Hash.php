<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Encoding;

final class Hash
{
    public static function sha256( string $data ): string
    {
        return hash( 'sha256', $data, true );
    }

    public static function sha256d( string $data ): string
    {
        return self::sha256( self::sha256( $data ) );
    }

    public static function hash160( string $data ): string
    {
        return hash( 'ripemd160', self::sha256( $data ), true );
    }

    public static function hmacSha512( string $key, string $data ): string
    {
        return hash_hmac( 'sha512', $data, $key, true );
    }

    /** BIP340 tagged hash. */
    public static function taggedHash( string $tag, string $data ): string
    {
        $t = self::sha256( $tag );
        return self::sha256( $t . $t . $data );
    }
}
