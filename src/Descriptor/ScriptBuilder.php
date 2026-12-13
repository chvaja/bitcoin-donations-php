<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Descriptor;

use BitcoinDonations\ConfigException;
use BitcoinDonations\Crypto\Secp256k1;
use BitcoinDonations\Encoding\Hash;

/** Builds the scripts and output keys behind the supported descriptor types. */
final class ScriptBuilder
{
    /** @param string[] $pubkeys compressed keys */
    public static function multisig( int $threshold, array $pubkeys, bool $sorted ): string
    {
        if ( $sorted ) {
            sort( $pubkeys, SORT_STRING );
        }
        $script = self::smallInt( $threshold );
        foreach ( $pubkeys as $key ) {
            $script .= "\x21" . $key;
        }
        return $script . self::smallInt( count( $pubkeys ) ) . "\xae";
    }

    private static function smallInt( int $n ): string
    {
        return $n <= 16 ? chr( 0x50 + $n ) : "\x01" . chr( $n );
    }

    /** BIP86 key-path-only output key (32-byte x-only) for a compressed internal key. */
    public static function taprootOutputKey( string $compressed ): string
    {
        $point = Secp256k1::decompress( $compressed );
        $x = Secp256k1::bytes32( $point[0] );
        $tweak = gmp_import( Hash::taggedHash( 'TapTweak', $x ) );
        if ( $tweak >= Secp256k1::order() ) {
            throw new ConfigException( 'invalid taproot tweak' );
        }
        $internal = Secp256k1::liftX( $point[0] );
        $output = Secp256k1::mulGPlus( $tweak, $internal );
        return Secp256k1::bytes32( $output[0] );
    }
}
