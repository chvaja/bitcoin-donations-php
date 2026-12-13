<?php
declare( strict_types = 1 );

use BitcoinDonations\Address\AddressCodec;
use BitcoinDonations\Encoding\Base58Check;
use BitcoinDonations\Encoding\Bech32;

/**
 * Why: address encoding errors lose money, and Base58Check/Bech32 are our own implementations.
 * Vectors: Bitcoin Core base58_encode_decode.json, BIP173 and BIP350 reference addresses.
 * Runs without GMP (list mode depends on it).
 */
final class EncodingTest extends TestCase
{
    public function testBase58CoreVectors(): void
    {
        $vectors = [
            [ '', '' ], [ '61', '2g' ], [ '626262', 'a3gV' ], [ '636363', 'aPEr' ],
            [ '73696d706c792061206c6f6e6720737472696e67', '2cFupjhnEsSn59qHXstmK2ffpLv2' ],
            [ '00eb15231dfceb60925886b67d065299925915aeb172c06647', '1NS17iag9jJgTHD1VXjvLCEnZuQ3rJDE9L' ],
            [ '516b6fcd0f', 'ABnLTmg' ], [ 'bf4f89001e670274dd', '3SEo3LWLoPntC' ], [ '572e4794', '3EFU7m' ],
            [ 'ecac89cad93923c02321', 'EJDM8drfXA6uyA' ], [ '10c8511e', 'Rt5zm' ], [ '00000000000000000000', '1111111111' ],
        ];
        foreach ( $vectors as [ $hex, $text ] ) {
            $this->assertSame( $text, Base58Check::encodeRaw( hex2bin( $hex ) ), "encode $hex" );
            $this->assertSame( hex2bin( $hex ), Base58Check::decodeRaw( $text ), "decode $text" );
        }
        $this->assertSame( null, Base58Check::decodeRaw( '0OIl' ), 'characters outside the alphabet' );
    }

    public function testBase58CheckRejectsCorruptedChecksum(): void
    {
        $good = '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2';
        $this->assertTrue( Base58Check::decode( $good ) !== null );
        $this->assertSame( null, Base58Check::decode( '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN3' ) );
    }

    public function testBech32ReferenceAddresses(): void
    {
        $valid = [
            'BC1QW508D6QEJXTDG4Y5R3ZARVARY0C5XW7KV8F3T4' => [ 0, '751e76e8199196d454941c45d1b3a323f1433bd6' ],
            'tb1qrp33g0q5c5txsp9arysrx4k6zdkfs4nce4xj0gdcccefvpysxf3q0sl5k7' => [ 0, '1863143c14c5166804bd19203356da136c985678cd4d27a1b8c6329604903262' ],
            'bc1p0xlxvlhemja6c4dqv22uapctqupfhlxm9h8z3k2e72q4k9hcz7vqzk5jj0' => [ 1, '79be667ef9dcbbac55a06295ce870b07029bfcdb2dce28d959f2815b16f81798' ],
        ];
        foreach ( $valid as $address => [ $version, $program ] ) {
            $decoded = Bech32::decodeSegwit( $address );
            $this->assertTrue( $decoded !== null, "valid: $address" );
            $this->assertSame( $version, $decoded['version'] );
            $this->assertSame( $program, bin2hex( $decoded['program'] ) );
            $this->assertSame( strtolower( $address ), Bech32::encodeSegwit( $decoded['hrp'], $version, $decoded['program'] ) );
        }
    }

    public function testBech32RejectsInvalid(): void
    {
        $invalid = [
            'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t5',   // bad checksum
            'BC13W508D6QEJXTDG4Y5R3ZARVARY0C5XW7KN40WF2',   // witness version 3 is bech32 (must be bech32m)
            'bc1rw5uspcuh',                                  // program too short
            'BC1QR508D6QEJXTDG4Y5R3ZARVARYV98GJ9P',         // v0 program of 16 bytes
            'tb1qrp33g0q5c5txsp9arysrx4k6zdkfs4nce4xj0gdcccefvpysxf3q0sL5k7', // mixed case
            'bc1gmk9yu',                                     // empty data
            'bc1p0xlxvlhemja6c4dqv22uapctqupfhlxm9h8z3k2e72q4k9hcz7vqh2y7hd', // v1 with bech32 checksum
        ];
        foreach ( $invalid as $address ) {
            $this->assertSame( null, Bech32::decodeSegwit( $address ), "invalid: $address" );
        }
    }

    public function testAddressCodecClassifiesTypesAndNetworks(): void
    {
        $cases = [
            '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2' => [ 'mainnet', AddressCodec::P2PKH ],
            '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy' => [ 'mainnet', AddressCodec::P2SH ],
            'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4' => [ 'mainnet', AddressCodec::P2WPKH ],
            'bc1p0xlxvlhemja6c4dqv22uapctqupfhlxm9h8z3k2e72q4k9hcz7vqzk5jj0' => [ 'mainnet', AddressCodec::P2TR ],
            'tb1qrp33g0q5c5txsp9arysrx4k6zdkfs4nce4xj0gdcccefvpysxf3q0sl5k7' => [ 'test', AddressCodec::P2WSH ],
            'mipcBbFg9gMiCh81Kj8tqqdgoZub1ZJRfn' => [ 'test', AddressCodec::P2PKH ],
        ];
        foreach ( $cases as $address => [ $family, $type ] ) {
            $info = AddressCodec::decode( $address );
            $this->assertTrue( $info !== null, $address );
            $this->assertSame( $family, $info['family'] );
            $this->assertSame( $type, $info['type'] );
        }
        $this->assertSame( null, AddressCodec::decode( 'not an address' ) );
    }
}
