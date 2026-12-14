<?php
declare( strict_types = 1 );

use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\Crypto\Secp256k1;

/**
 * Why: wrong derivation sends donations to unspendable addresses (loss of money).
 * Vectors: BIP32 test vector 1. The generator table is checked against the table-free reference multiplication
 * because a bad table entry would only show up for some keys.
 */
final class KeyDerivationTest extends TestCase
{
    public function testGeneratorTableMatchesReferenceMultiplication(): void
    {
        $this->requireGmp();
        $n = Secp256k1::order();
        $ks = [ gmp_init( 1 ), gmp_init( 15 ), gmp_init( 16 ), gmp_init( 255 ), $n - 1, $n >> 1, gmp_init( '8000000000000000000000000000000000000000000000000000000000000000', 16 ) ];
        for ( $i = 0; $i < 8; $i++ ) {
            $ks[] = gmp_mod( gmp_import( hash( 'sha256', "k$i", true ) ), $n );
        }
        foreach ( $ks as $k ) {
            $fast = Secp256k1::mulGPlus( $k );
            $slow = Secp256k1::mulGSlow( $k );
            $this->assertSame( gmp_strval( $slow[0], 16 ), gmp_strval( $fast[0], 16 ), 'x for k=' . gmp_strval( $k, 16 ) );
            $this->assertSame( gmp_strval( $slow[1], 16 ), gmp_strval( $fast[1], 16 ), 'y for k=' . gmp_strval( $k, 16 ) );
        }
    }

    /** Every entry of the committed table (not a sample): a single wrong entry would misdirect only some wallets' keys. */
    public function testWholeGeneratorTableMatchesReferenceMultiplication(): void
    {
        $this->requireGmp();
        $entries = BitcoinDonations\Crypto\GeneratorTable::entries();
        $this->assertSame( 64 * 15, count( $entries ), 'table size' );
        foreach ( $entries as $position => $entry ) {
            $window = intdiv( $position, 15 );
            $digit = $position % 15 + 1;
            $point = Secp256k1::mulGSlow( gmp_mul( gmp_pow( 16, $window ), $digit ) );
            $expected = bin2hex( Secp256k1::bytes32( $point[0] ) ) . bin2hex( Secp256k1::bytes32( $point[1] ) );
            $this->assertSame( $expected, $entry, "table entry window $window digit $digit" );
        }
    }

    public function testBip32PublicDerivation(): void
    {
        $this->requireGmp();
        $m0h = ExtendedPublicKey::parse( 'xpub68Gmy5EdvgibQVfPdqkBBCHxA5htiqg55crXYuXoQRKfDBFA1WEjWgP6LHhwBZeNK1VTsfTFUHCdrfp1bgwQ9xv5ski8PX9rL2dZXvgGDnw' );
        $this->assertSame( '035a784662a4a20a65bf6aab9ae98a6c068a81c52e4b032c0fb5400c706cfccc56', bin2hex( $m0h->compressedKey() ) );
        $this->assertSame( '03501e454bf00751f24b1b489aa925215d66af2234e3891c3b21a52bedb3cd711c', bin2hex( $m0h->derive( 1 )->compressedKey() ) );
    }

    public function testPrivateKeysAreRefused(): void
    {
        $xprv = 'xprv9s21ZrQH143K3QTDL4LXw2F7HEK3wJUD2nW2nRk4stbPy6cq3jPPqjiChkVvvNKmPGJxWUtg6LnF5kejMRNNU3TGtRBeJgk33yuGBxrMPHi';
        $this->assertRejected( static fn () => ExtendedPublicKey::parse( $xprv ), $xprv );
    }

    public function testCorruptedKeysAreRejected(): void
    {
        $good = 'xpub661MyMwAqRbcFtXgS5sYJABqqG9YLmC4Q1Rdap9gSE8NqtwybGhePY2gZ29ESFjqJoCu1Rupje8YtGqsefD265TMg7usUDFdp6W1EGMcet8';
        $this->requireGmp();
        $this->assertTrue( ExtendedPublicKey::parse( $good ) !== null, 'control: the unmodified key parses' );
        $this->assertRejected( static fn () => ExtendedPublicKey::parse( substr( $good, 0, -1 ) . '9' ) );
        $this->assertRejected( static fn () => ExtendedPublicKey::parse( substr( $good, 0, -4 ) ) );
    }

    public function testHardenedDerivationIsImpossible(): void
    {
        $this->requireGmp();
        $key = ExtendedPublicKey::parse( 'xpub661MyMwAqRbcFtXgS5sYJABqqG9YLmC4Q1Rdap9gSE8NqtwybGhePY2gZ29ESFjqJoCu1Rupje8YtGqsefD265TMg7usUDFdp6W1EGMcet8' );
        $this->assertRejected( static fn () => $key->derive( 0x80000000 ) );
    }
}
