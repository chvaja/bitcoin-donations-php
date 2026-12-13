<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Encoding;

/** Bech32 (BIP173) and Bech32m (BIP350). */
final class Bech32
{
    public const BECH32 = 1;
    public const BECH32M = 0x2bc830a3;

    private const CHARSET = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
    private const GENERATOR = [ 0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3 ];

    /** @param int[] $values */
    private static function polymod( array $values ): int
    {
        $chk = 1;
        foreach ( $values as $value ) {
            $top = $chk >> 25;
            $chk = ( ( $chk & 0x1ffffff ) << 5 ) ^ $value;
            for ( $i = 0; $i < 5; $i++ ) {
                if ( ( $top >> $i ) & 1 ) {
                    $chk ^= self::GENERATOR[ $i ];
                }
            }
        }
        return $chk;
    }

    /** @return int[] */
    private static function hrpExpand( string $hrp ): array
    {
        $out = [];
        $length = strlen( $hrp );
        for ( $i = 0; $i < $length; $i++ ) {
            $out[] = ord( $hrp[ $i ] ) >> 5;
        }
        $out[] = 0;
        for ( $i = 0; $i < $length; $i++ ) {
            $out[] = ord( $hrp[ $i ] ) & 31;
        }
        return $out;
    }

    /** @param int[] $data 5-bit values */
    public static function encodeRaw( string $hrp, array $data, int $spec ): string
    {
        $values = array_merge( self::hrpExpand( $hrp ), $data, [ 0, 0, 0, 0, 0, 0 ] );
        $mod = self::polymod( $values ) ^ $spec;
        $out = $hrp . '1';
        foreach ( $data as $d ) {
            $out .= self::CHARSET[ $d ];
        }
        for ( $i = 0; $i < 6; $i++ ) {
            $out .= self::CHARSET[ ( $mod >> ( 5 * ( 5 - $i ) ) ) & 31 ];
        }
        return $out;
    }

    /** @return array{hrp: string, data: int[], spec: int}|null */
    public static function decodeRaw( string $text ): ?array
    {
        $length = strlen( $text );
        if ( $length < 8 || $length > 90 ) {
            return null;
        }
        if ( $text !== strtolower( $text ) && $text !== strtoupper( $text ) ) {
            return null;
        }
        $text = strtolower( $text );
        for ( $i = 0; $i < $length; $i++ ) {
            $c = ord( $text[ $i ] );
            if ( $c < 33 || $c > 126 ) {
                return null;
            }
        }
        $pos = strrpos( $text, '1' );
        if ( $pos === false || $pos < 1 || $pos + 7 > $length ) {
            return null;
        }
        $hrp = substr( $text, 0, $pos );
        $data = [];
        for ( $i = $pos + 1; $i < $length; $i++ ) {
            $d = strpos( self::CHARSET, $text[ $i ] );
            if ( $d === false ) {
                return null;
            }
            $data[] = $d;
        }
        $check = self::polymod( array_merge( self::hrpExpand( $hrp ), $data ) );
        if ( $check === self::BECH32 ) {
            $spec = self::BECH32;
        } elseif ( $check === self::BECH32M ) {
            $spec = self::BECH32M;
        } else {
            return null;
        }
        return [ 'hrp' => $hrp, 'data' => array_slice( $data, 0, -6 ), 'spec' => $spec ];
    }

    /**
     * @param int[] $data
     * @return int[]|null
     */
    public static function convertBits( array $data, int $from, int $to, bool $pad ): ?array
    {
        $acc = 0;
        $bits = 0;
        $out = [];
        $maxv = ( 1 << $to ) - 1;
        foreach ( $data as $value ) {
            if ( $value < 0 || ( $value >> $from ) !== 0 ) {
                return null;
            }
            $acc = ( ( $acc << $from ) | $value ) & 0xffffffff;
            $bits += $from;
            while ( $bits >= $to ) {
                $bits -= $to;
                $out[] = ( $acc >> $bits ) & $maxv;
            }
        }
        if ( $pad ) {
            if ( $bits > 0 ) {
                $out[] = ( $acc << ( $to - $bits ) ) & $maxv;
            }
        } elseif ( $bits >= $from || ( ( $acc << ( $to - $bits ) ) & $maxv ) !== 0 ) {
            return null;
        }
        return $out;
    }

    /** Encodes a segwit address from a witness version and program bytes. */
    public static function encodeSegwit( string $hrp, int $version, string $program ): string
    {
        $data = self::convertBits( array_values( unpack( 'C*', $program ) ), 8, 5, true );
        $spec = $version === 0 ? self::BECH32 : self::BECH32M;
        return self::encodeRaw( $hrp, array_merge( [ $version ], $data ), $spec );
    }

    /** @return array{hrp: string, version: int, program: string}|null */
    public static function decodeSegwit( string $text ): ?array
    {
        $raw = self::decodeRaw( $text );
        if ( $raw === null || $raw['data'] === [] ) {
            return null;
        }
        $version = $raw['data'][0];
        if ( $version > 16 ) {
            return null;
        }
        if ( ( $version === 0 ) !== ( $raw['spec'] === self::BECH32 ) ) {
            return null;
        }
        $bytes = self::convertBits( array_slice( $raw['data'], 1 ), 5, 8, false );
        if ( $bytes === null || count( $bytes ) < 2 || count( $bytes ) > 40 ) {
            return null;
        }
        if ( $version === 0 && count( $bytes ) !== 20 && count( $bytes ) !== 32 ) {
            return null;
        }
        return [ 'hrp' => $raw['hrp'], 'version' => $version, 'program' => pack( 'C*', ...$bytes ) ];
    }
}
