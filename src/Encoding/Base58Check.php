<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Encoding;

/** Base58Check using plain byte arithmetic, so it works without ext-gmp. */
final class Base58Check
{
    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function encode( string $payload ): string
    {
        return self::encodeRaw( $payload . substr( Hash::sha256d( $payload ), 0, 4 ) );
    }

    /** Returns the payload without checksum, or null when characters or checksum are invalid. */
    public static function decode( string $text ): ?string
    {
        $raw = self::decodeRaw( $text );
        if ( $raw === null || strlen( $raw ) < 4 ) {
            return null;
        }
        $payload = substr( $raw, 0, -4 );
        if ( substr( Hash::sha256d( $payload ), 0, 4 ) !== substr( $raw, -4 ) ) {
            return null;
        }
        return $payload;
    }

    public static function encodeRaw( string $bytes ): string
    {
        $zeros = strlen( $bytes ) - strlen( ltrim( $bytes, "\0" ) );
        $digits = [];
        $length = strlen( $bytes );
        for ( $i = $zeros; $i < $length; $i++ ) {
            $carry = ord( $bytes[ $i ] );
            $count = count( $digits );
            for ( $j = 0; $j < $count; $j++ ) {
                $carry += $digits[ $j ] << 8;
                $digits[ $j ] = $carry % 58;
                $carry = intdiv( $carry, 58 );
            }
            while ( $carry > 0 ) {
                $digits[] = $carry % 58;
                $carry = intdiv( $carry, 58 );
            }
        }
        $out = str_repeat( '1', $zeros );
        for ( $j = count( $digits ) - 1; $j >= 0; $j-- ) {
            $out .= self::ALPHABET[ $digits[ $j ] ];
        }
        return $out;
    }

    public static function decodeRaw( string $text ): ?string
    {
        $length = strlen( $text );
        $zeros = 0;
        while ( $zeros < $length && $text[ $zeros ] === '1' ) {
            $zeros++;
        }
        $bytes = [];
        for ( $i = $zeros; $i < $length; $i++ ) {
            $carry = strpos( self::ALPHABET, $text[ $i ] );
            if ( $carry === false ) {
                return null;
            }
            $count = count( $bytes );
            for ( $j = 0; $j < $count; $j++ ) {
                $carry += $bytes[ $j ] * 58;
                $bytes[ $j ] = $carry & 0xff;
                $carry >>= 8;
            }
            while ( $carry > 0 ) {
                $bytes[] = $carry & 0xff;
                $carry >>= 8;
            }
        }
        $out = str_repeat( "\0", $zeros );
        for ( $j = count( $bytes ) - 1; $j >= 0; $j-- ) {
            $out .= chr( $bytes[ $j ] );
        }
        return $out;
    }
}
