<?php
declare( strict_types = 1 );

use BitcoinDonations\Config;

/**
 * Why: bad input must never produce a displayed address (loss of money) — wrong network, typo or duplicate in a
 * list, ambiguous bare xpub type, private keys, two inputs at once. Also the install confirmation invariant.
 */
final class ConfigTest extends TestCase
{
    private const ZPUB = 'zpub6rFR7y4Q2AijBEqTUquhVz398htDFrtymD9xYYfG1m4wAcvPhXNfE3EfH1r1ADqtfSdVCToUG868RvUUkgDKf31mGDtKsAYz2oz2AGutZYs';
    private const XPUB = 'xpub661MyMwAqRbcFtXgS5sYJABqqG9YLmC4Q1Rdap9gSE8NqtwybGhePY2gZ29ESFjqJoCu1Rupje8YtGqsefD265TMg7usUDFdp6W1EGMcet8';
    private const A1 = '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2';
    private const A2 = '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy';
    private const A3 = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';

    private function config( array $values ): Config
    {
        $dir = $this->tempDir();
        return new Config( $values + [ 'storage_dir' => $dir . '/storage' ], $dir );
    }

    public function testBareKeyTypeRules(): void
    {
        $this->requireGmp();
        $this->assertSame( 'bc1qcr8te4kr609gcawutmrza0j4xv80jy8z306fyu', $this->config( [ 'xpub' => self::ZPUB ] )->source()->addressAt( 0 ) );
        $bare = $this->config( [ 'xpub' => self::XPUB ] );
        $explicit = $this->config( [ 'xpub' => self::XPUB, 'script_type' => 'wpkh' ] );
        $this->assertSame( $explicit->source()->addressAt( 0 ), $bare->source()->addressAt( 0 ), 'a bare xpub defaults to Native SegWit' );
        $this->assertTrue( $bare->scriptTypeAssumed() && ! $explicit->scriptTypeAssumed() && ! $this->config( [ 'xpub' => self::ZPUB ] )->scriptTypeAssumed() );
        $this->assertTrue( str_starts_with( (string) $bare->source()->addressAt( 0 ), 'bc1q' ) );
        $this->assertRejected( fn () => $this->config( [ 'xpub' => self::XPUB, 'script_type' => 'segwit' ] )->source() );
        $this->assertTrue( $this->config( [ 'xpub' => self::XPUB, 'script_type' => 'pkh' ] )->source()->addressAt( 0 )[0] === '1' );
        $this->assertTrue( $this->config( [ 'xpub' => self::XPUB, 'script_type' => 'wpkh' ] )->source()->addressAt( 0 ) !== null );
        $this->assertRejected( fn () => $this->config( [ 'xpub' => self::ZPUB, 'script_type' => 'pkh' ] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'xpub' => 'Zpub74dsPPyiGqXBcyYFUwXpW6JSBbZ3EKWFPC6GTEiRMafkPBYuVgZqq6ZYYJJBSwRYWFeSYzaEGqNVJApMfRSSxHShZoUqEpTLNZgKsHQJZkx' ] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'descriptor' => 'wpkh(' . self::XPUB . '/0/*)', 'script_type' => 'wpkh' ] )->source() );
    }

    public function testNetworkMustAgreeWithInput(): void
    {
        $this->requireGmp();
        $tb = 'tb1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx';
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ self::A1, $tb ] ] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ $tb ] ] )->source(), 'test input without a declared network' );
        $this->assertSame( 'signet', $this->config( [ 'addresses' => [ $tb ], 'network' => 'signet' ] )->network()->name );
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ self::A1 ], 'network' => 'signet' ] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'xpub' => self::ZPUB, 'network' => 'testnet4' ] )->source() );
        $testKey = 'tpubD6NzVbkrYhZ4XgiXtGrdW5XDAPFCL9h7we1vwNCpn8tGbBcgfVYjXyhWo4E1xkh56hjod1RhGjxbaTLV3X4FyWuejifB9jusQ46QzG87VKp';
        $this->assertRejected( fn () => $this->config( [ 'xpub' => $testKey, 'script_type' => 'wpkh', 'network' => 'mainnet' ] )->source() );
        $this->assertSame( 'signet', $this->config( [ 'xpub' => $testKey, 'script_type' => 'wpkh', 'network' => 'signet' ] )->network()->name );
    }

    public function testAddressListIsValidatedAsAWhole(): void
    {
        $typo = substr( self::A1, 0, -1 ) . '3';
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ self::A1, $typo, self::A2 ] ] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ self::A1, self::A2, self::A1 ] ] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ self::A3, strtoupper( self::A3 ) ] ] )->source(), 'case-insensitive duplicate' );
        $this->assertSame( self::A2, $this->config( [ 'addresses' => "# my list\n" . self::A1 . "\n\n" . self::A2 . "\n" ] )->source()->addressAt( 1 ) );
    }

    public function testExactlyOneInputIsAllowed(): void
    {
        $this->assertRejected( fn () => $this->config( [] )->source() );
        $this->assertRejected( fn () => $this->config( [ 'addresses' => [ self::A1 ], 'xpub' => self::ZPUB ] )->source() );
    }

    public function testConfirmationIsRequiredForEveryInputKind(): void
    {
        $list = [ self::A1, self::A2, self::A3, 'bc1qrp33g0q5c5txsp9arysrx4k6zdkfs4nce4xj0gdcccefvpysxf3qccfmv3' ];
        $this->assertTrue( ! $this->config( [ 'addresses' => $list ] )->isConfirmed(), 'missing confirmation' );
        $this->assertTrue( ! $this->config( [ 'addresses' => $list, 'confirmed_addresses' => [ self::A1, self::A2 ] ] )->isConfirmed(), 'too few' );
        $this->assertTrue( ! $this->config( [ 'addresses' => $list, 'confirmed_addresses' => [ self::A1, self::A3, self::A2 ] ] )->isConfirmed(), 'wrong order' );
        $this->assertTrue( $this->config( [ 'addresses' => $list, 'confirmed_addresses' => [ self::A1, self::A2, strtoupper( self::A3 ) ] ] )->isConfirmed(), 'bech32 case is normalised' );
        $this->requireGmp();
        $first = $this->config( [ 'xpub' => self::ZPUB ] )->source();
        $confirmed = [ $first->addressAt( 0 ), $first->addressAt( 1 ), $first->addressAt( 2 ) ];
        $this->assertTrue( $this->config( [ 'xpub' => self::ZPUB, 'confirmed_addresses' => $confirmed ] )->isConfirmed() );
        $this->assertTrue( ! $this->config( [ 'xpub' => self::XPUB, 'script_type' => 'wpkh', 'confirmed_addresses' => $confirmed ] )->isConfirmed(), 'other wallet' );
    }
}
