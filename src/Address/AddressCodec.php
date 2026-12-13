<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Address;

use BitcoinDonations\Encoding\Base58Check;
use BitcoinDonations\Encoding\Bech32;
use BitcoinDonations\Network;

/** Encodes and validates the address types this component supports. Needs no GMP. */
final class AddressCodec
{
    public const P2PKH = 'p2pkh';
    public const P2SH = 'p2sh';
    public const P2WPKH = 'p2wpkh';
    public const P2WSH = 'p2wsh';
    public const P2TR = 'p2tr';

    public static function encodeP2pkh( string $hash160, Network $network ): string
    {
        return Base58Check::encode( chr( $network->p2pkhVersion() ) . $hash160 );
    }

    public static function encodeP2sh( string $hash160, Network $network ): string
    {
        return Base58Check::encode( chr( $network->p2shVersion() ) . $hash160 );
    }

    public static function encodeWitness( int $version, string $program, Network $network ): string
    {
        return Bech32::encodeSegwit( $network->hrp(), $version, $program );
    }

    /**
     * @return array{family: string, type: string, canonical: string, bech32: bool}|null
     *         null when the text is not a valid address of a supported type.
     */
    public static function decode( string $address ): ?array
    {
        $segwit = Bech32::decodeSegwit( $address );
        if ( $segwit !== null ) {
            $family = match ( $segwit['hrp'] ) {
                'bc' => 'mainnet',
                'tb' => 'test',
                default => null,
            };
            $type = null;
            $length = strlen( $segwit['program'] );
            if ( $segwit['version'] === 0 && $length === 20 ) {
                $type = self::P2WPKH;
            } elseif ( $segwit['version'] === 0 && $length === 32 ) {
                $type = self::P2WSH;
            } elseif ( $segwit['version'] === 1 && $length === 32 ) {
                $type = self::P2TR;
            }
            if ( $family === null || $type === null ) {
                return null;
            }
            return [ 'family' => $family, 'type' => $type, 'canonical' => strtolower( $address ), 'bech32' => true ];
        }

        $payload = Base58Check::decode( $address );
        if ( $payload === null || strlen( $payload ) !== 21 ) {
            return null;
        }
        $version = ord( $payload[0] );
        $map = [
            0x00 => [ 'mainnet', self::P2PKH ],
            0x05 => [ 'mainnet', self::P2SH ],
            0x6f => [ 'test', self::P2PKH ],
            0xc4 => [ 'test', self::P2SH ],
        ];
        if ( ! isset( $map[ $version ] ) ) {
            return null;
        }
        return [ 'family' => $map[ $version ][0], 'type' => $map[ $version ][1], 'canonical' => $address, 'bech32' => false ];
    }
}
