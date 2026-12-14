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

    /** On-chain address plus a reusable BOLT12 offer in one request; wallets without Lightning ignore the extra parameter. */
    public static function unifiedUri( string $address, string $offer ): string
    {
        return 'bitcoin:' . $address . '?lno=' . $offer;
    }

    /**
     * QR payload of the unified request: the scheme, the bech32 address and the offer are upper case (each bech32
     * string in one case only), so that the long parts can be drawn in the denser alphanumeric QR mode. The parameter
     * name stays lower case, as in the plain URI. No label: the offer is already long.
     */
    public static function unifiedQrPayload( string $address, string $offer ): string
    {
        $info = AddressCodec::decode( $address );
        $shownAddress = $info !== null && $info['bech32'] ? strtoupper( $address ) : $address;
        return 'BITCOIN:' . $shownAddress . '?lno=' . strtoupper( $offer );
    }
}
