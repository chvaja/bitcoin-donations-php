<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Descriptor;

/** Output descriptor checksum (BIP380). Requires 64-bit PHP. */
final class Checksum
{
    private const INPUT_CHARSET = '0123456789()[],\'/*abcdefgh@:$%{}IJKLMNOPQRSTUVWXYZ&+-.;<=>?!^_|~ijklmnopqrstuvwxyzABCDEFGH`#"\\ ';
    private const CHECKSUM_CHARSET = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
    private const GENERATOR = [ 0xf5dee51989, 0xa9fdca3312, 0x1bab10e32d, 0x3706b1677a, 0x644d626ffd ];

    /** @param int[] $symbols */
    private static function polymod( array $symbols ): int
    {
        $chk = 1;
        foreach ( $symbols as $value ) {
            $top = $chk >> 35;
            $chk = ( ( $chk & 0x7ffffffff ) << 5 ) ^ $value;
            for ( $i = 0; $i < 5; $i++ ) {
                if ( ( $top >> $i ) & 1 ) {
                    $chk ^= self::GENERATOR[ $i ];
                }
            }
        }
        return $chk;
    }

    /** @return int[]|null */
    private static function expand( string $text ): ?array
    {
        $groups = [];
        $symbols = [];
        $length = strlen( $text );
        for ( $i = 0; $i < $length; $i++ ) {
            $v = strpos( self::INPUT_CHARSET, $text[ $i ] );
            if ( $v === false ) {
                return null;
            }
            $symbols[] = $v & 31;
            $groups[] = $v >> 5;
            if ( count( $groups ) === 3 ) {
                $symbols[] = $groups[0] * 9 + $groups[1] * 3 + $groups[2];
                $groups = [];
            }
        }
        if ( count( $groups ) === 1 ) {
            $symbols[] = $groups[0];
        } elseif ( count( $groups ) === 2 ) {
            $symbols[] = $groups[0] * 3 + $groups[1];
        }
        return $symbols;
    }

    /** Returns the 8-character checksum for a descriptor without checksum, or null for invalid characters. */
    public static function compute( string $descriptor ): ?string
    {
        $symbols = self::expand( $descriptor );
        if ( $symbols === null ) {
            return null;
        }
        $check = self::polymod( array_merge( $symbols, [ 0, 0, 0, 0, 0, 0, 0, 0 ] ) ) ^ 1;
        $out = '';
        for ( $i = 0; $i < 8; $i++ ) {
            $out .= self::CHECKSUM_CHARSET[ ( $check >> ( 5 * ( 7 - $i ) ) ) & 31 ];
        }
        return $out;
    }

    public static function verify( string $descriptor, string $checksum ): bool
    {
        if ( strlen( $checksum ) !== 8 ) {
            return false;
        }
        $expected = self::compute( $descriptor );
        return $expected !== null && hash_equals( $expected, $checksum );
    }

    /**
     * Splits an optional "#checksum" suffix. Returns [ body, checksum|null ]; throws on a bad checksum.
     * @return array{0: string, 1: ?string}
     */
    public static function split( string $text ): array
    {
        $text = trim( $text );
        $pos = strrpos( $text, '#' );
        if ( $pos === false ) {
            return [ $text, null ];
        }
        $body = substr( $text, 0, $pos );
        $checksum = substr( $text, $pos + 1 );
        if ( ! self::verify( $body, $checksum ) ) {
            throw new \BitcoinDonations\ConfigException( 'descriptor checksum does not match' );
        }
        return [ $body, $checksum ];
    }
}
