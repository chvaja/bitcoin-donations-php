<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Crypto;

use BitcoinDonations\ConfigException;

/**
 * secp256k1 arithmetic over ext-gmp. Public data only, not constant time.
 * Points are affine [ GMP x, GMP y ] pairs; the point at infinity is never returned (an exception is thrown).
 * Every multiplication this product needs is k*G, so it uses a precomputed 4-bit window table.
 */
final class Secp256k1
{
    private static ?\GMP $p = null;
    private static ?\GMP $n = null;
    /** @var array{0: \GMP, 1: \GMP}|null */
    private static ?array $g = null;

    private static function init(): void
    {
        if ( self::$p !== null ) {
            return;
        }
        if ( ! extension_loaded( 'gmp' ) ) {
            throw new ConfigException( 'ext-gmp is required for descriptor and xpub mode (or use a list of addresses)' );
        }
        self::$p = gmp_init( 'FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEFFFFFC2F', 16 );
        self::$n = gmp_init( 'FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16 );
        self::$g = [
            gmp_init( '79BE667EF9DCBBAC55A06295CE870B07029BFCDB2DCE28D959F2815B16F81798', 16 ),
            gmp_init( '483ADA7726A3C4655DA4FBFC0E1108A8FD17B448A68554199C47D08FFB10D4B8', 16 ),
        ];
    }

    public static function order(): \GMP
    {
        self::init();
        return self::$n;
    }

    /** @return array{0: \GMP, 1: \GMP} */
    public static function generator(): array
    {
        self::init();
        return self::$g;
    }

    private static function mod( \GMP $a ): \GMP
    {
        $r = $a % self::$p;
        return $r < 0 ? $r + self::$p : $r;
    }

    /** Returns the point with the given x and even y, or null when x is not on the curve. */
    public static function liftX( \GMP $x ): ?array
    {
        self::init();
        if ( $x >= self::$p ) {
            return null;
        }
        $y2 = self::mod( $x * $x * $x + 7 );
        $y = gmp_powm( $y2, ( self::$p + 1 ) >> 2, self::$p );
        if ( self::mod( $y * $y ) != $y2 ) {
            return null;
        }
        if ( gmp_testbit( $y, 0 ) ) {
            $y = self::$p - $y;
        }
        return [ $x, $y ];
    }

    /** @return array{0: \GMP, 1: \GMP} */
    public static function decompress( string $pub ): array
    {
        self::init();
        if ( strlen( $pub ) !== 33 || ( $pub[0] !== "\x02" && $pub[0] !== "\x03" ) ) {
            throw new ConfigException( 'invalid public key encoding' );
        }
        $point = self::liftX( gmp_import( substr( $pub, 1 ) ) );
        if ( $point === null ) {
            throw new ConfigException( 'public key is not on the curve' );
        }
        if ( gmp_testbit( $point[1], 0 ) !== ( $pub[0] === "\x03" ) ) {
            $point[1] = self::$p - $point[1];
        }
        return $point;
    }

    public static function compress( array $point ): string
    {
        return ( gmp_testbit( $point[1], 0 ) ? "\x03" : "\x02" ) . self::bytes32( $point[0] );
    }

    /** 32-byte big-endian encoding, left-padded with zeros. */
    public static function bytes32( \GMP $value ): string
    {
        return str_pad( gmp_export( $value ), 32, "\0", STR_PAD_LEFT );
    }

    /** k*G + P (P optional) using the precomputed table. k in [0, n). */
    public static function mulGPlus( \GMP $k, ?array $point = null ): array
    {
        self::init();
        $hex = str_pad( gmp_strval( $k, 16 ), 64, '0', STR_PAD_LEFT );
        $table = GeneratorTable::entries();
        $acc = null;
        for ( $w = 0; $w < 64; $w++ ) {
            $digit = hexdec( $hex[ 63 - $w ] );
            if ( $digit === 0 ) {
                continue;
            }
            $entry = $table[ $w * 15 + $digit - 1 ];
            $acc = self::addMixed( $acc, [ gmp_init( substr( $entry, 0, 64 ), 16 ), gmp_init( substr( $entry, 64 ), 16 ) ] );
        }
        if ( $point !== null ) {
            $acc = self::addMixed( $acc, $point );
        }
        return self::toAffine( $acc );
    }

    /** k*G without the table (reference implementation and table generator). */
    public static function mulGSlow( \GMP $k ): array
    {
        self::init();
        $acc = null;
        $addend = self::$g;
        $bits = strrev( gmp_strval( $k, 2 ) );
        $length = strlen( $bits );
        $jac = [ $addend[0], $addend[1], gmp_init( 1 ) ];
        for ( $i = 0; $i < $length; $i++ ) {
            if ( $bits[ $i ] === '1' ) {
                $acc = $acc === null ? $jac : self::addJacobian( $acc, $jac );
            }
            $jac = self::double( $jac );
        }
        return self::toAffine( $acc );
    }

    /** @return array{0: \GMP, 1: \GMP, 2: \GMP}|null */
    private static function double( ?array $j ): ?array
    {
        if ( $j === null || $j[1] == 0 ) {
            return null;
        }
        [ $x, $y, $z ] = $j;
        $a = self::mod( $x * $x );
        $b = self::mod( $y * $y );
        $c = self::mod( $b * $b );
        $d = self::mod( 2 * ( ( $x + $b ) * ( $x + $b ) - $a - $c ) );
        $e = 3 * $a;
        $f = self::mod( $e * $e );
        $x3 = self::mod( $f - 2 * $d );
        $y3 = self::mod( $e * ( $d - $x3 ) - 8 * $c );
        $z3 = self::mod( 2 * $y * $z );
        return [ $x3, $y3, $z3 ];
    }

    /** Adds an affine point to a Jacobian accumulator. */
    private static function addMixed( ?array $j, array $q ): ?array
    {
        if ( $j === null ) {
            return [ $q[0], $q[1], gmp_init( 1 ) ];
        }
        [ $x1, $y1, $z1 ] = $j;
        $z1z1 = self::mod( $z1 * $z1 );
        $u2 = self::mod( $q[0] * $z1z1 );
        $s2 = self::mod( $q[1] * $z1 * $z1z1 );
        $h = self::mod( $u2 - $x1 );
        $r = self::mod( 2 * ( $s2 - $y1 ) );
        if ( $h == 0 ) {
            return $r == 0 ? self::double( $j ) : null;
        }
        $hh = self::mod( $h * $h );
        $i = 4 * $hh;
        $jj = self::mod( $h * $i );
        $v = self::mod( $x1 * $i );
        $x3 = self::mod( $r * $r - $jj - 2 * $v );
        $y3 = self::mod( $r * ( $v - $x3 ) - 2 * $y1 * $jj );
        $z3 = self::mod( ( $z1 + $h ) * ( $z1 + $h ) - $z1z1 - $hh );
        return [ $x3, $y3, $z3 ];
    }

    /** General Jacobian addition (used only by the slow reference path). */
    private static function addJacobian( array $a, array $b ): ?array
    {
        $zinv = gmp_invert( $b[2], self::$p );
        $zinv2 = self::mod( $zinv * $zinv );
        return self::addMixed( $a, [ self::mod( $b[0] * $zinv2 ), self::mod( $b[1] * $zinv2 * $zinv ) ] );
    }

    /** @return array{0: \GMP, 1: \GMP} */
    private static function toAffine( ?array $j ): array
    {
        if ( $j === null ) {
            throw new ConfigException( 'derived key is the point at infinity' );
        }
        $zinv = gmp_invert( $j[2], self::$p );
        $zinv2 = self::mod( $zinv * $zinv );
        return [ self::mod( $j[0] * $zinv2 ), self::mod( $j[1] * $zinv2 * $zinv ) ];
    }
}
