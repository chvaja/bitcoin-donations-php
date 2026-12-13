<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

use BitcoinDonations\Address\AddressCodec;

final class Bip21
{
    public static function uri( string $address, string $label = '' ): string
    {
        $uri = 'bitcoin:' . $address;
        return $label === '' ? $uri : $uri . '?label=' . rawurlencode( $label );
    }

    /**
     * Payload for QR encoding. Bech32 addresses are upper-cased (denser alphanumeric QR);
     * base58 addresses are case sensitive and are left untouched.
     */
    public static function qrPayload( string $address, string $label = '' ): string
    {
        $info = AddressCodec::decode( $address );
        $uri = self::uri( $address, $label );
        if ( $info === null || ! $info['bech32'] ) {
            return $uri;
        }
        $question = strpos( $uri, '?' );
        $head = $question === false ? $uri : substr( $uri, 0, $question );
        $tail = $question === false ? '' : substr( $uri, $question );
        return strtoupper( $head ) . $tail;
    }
}
