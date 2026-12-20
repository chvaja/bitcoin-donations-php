<?php
declare( strict_types = 1 );

use BitcoinDonations\Bip32\ExtendedPublicKey;
use BitcoinDonations\Descriptor\Checksum;
use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Network;

/**
 * Why: a descriptor that is accepted but mis-derived, or a change branch / private key that is accepted, is a
 * loss-of-funds or secrecy failure. Vectors: BIP380 checksums, BIP84, BIP49 and BIP86 first addresses.
 * Rejection cases are security invariants (spec: private keys, scripts, hardened steps, change branch).
 */
final class DescriptorTest extends TestCase
{
    private const XPUB = 'xpub661MyMwAqRbcFtXgS5sYJABqqG9YLmC4Q1Rdap9gSE8NqtwybGhePY2gZ29ESFjqJoCu1Rupje8YtGqsefD265TMg7usUDFdp6W1EGMcet8';
    private const XPUB2 = 'xpub68Gmy5EdvgibQVfPdqkBBCHxA5htiqg55crXYuXoQRKfDBFA1WEjWgP6LHhwBZeNK1VTsfTFUHCdrfp1bgwQ9xv5ski8PX9rL2dZXvgGDnw';

    public function testChecksumVectors(): void
    {
        $this->assertSame( '89f8spxm', Checksum::compute( 'raw(deadbeef)' ) );
        $this->assertSame( '8zl0zxma', Checksum::compute( 'wpkh(02f9308a019258c31049344f85f89d5229b531c845836f99b08601f113bce036f9)' ) );
        $this->assertTrue( Checksum::verify( 'raw(deadbeef)', '89f8spxm' ) );
        $this->assertTrue( ! Checksum::verify( 'raw(deadbeef)', '89f8spxn' ) );
    }

    public function testBadChecksumIsRejectedAndMissingChecksumAccepted(): void
    {
        $this->requireGmp();
        $body = 'wpkh(' . self::XPUB . '/0/*)';
        $good = $body . '#' . Checksum::compute( $body );
        $this->assertSame( 'wpkh', Descriptor::parse( $good )->type );
        $this->assertSame( 'wpkh', Descriptor::parse( $body )->type );
        $this->assertRejected( static fn () => Descriptor::parse( $body . '#aaaaaaaa' ) );
    }

    public function testBipFirstAddresses(): void
    {
        $this->requireGmp();
        $main = Network::fromName( Network::MAINNET );
        $plain = static fn ( string $key ): string => ExtendedPublicKey::parse( $key )->toPlainString();
        $zpub = $plain( 'zpub6rFR7y4Q2AijBEqTUquhVz398htDFrtymD9xYYfG1m4wAcvPhXNfE3EfH1r1ADqtfSdVCToUG868RvUUkgDKf31mGDtKsAYz2oz2AGutZYs' );
        $this->assertSame( 'bc1qcr8te4kr609gcawutmrza0j4xv80jy8z306fyu', Descriptor::parse( "wpkh($zpub/0/*)" )->addressAt( 0, $main ) );
        $this->assertSame( 'bc1qnjg0jd8228aq7egyzacy8cys3knf9xvrerkf9g', Descriptor::parse( "wpkh($zpub/0/*)" )->addressAt( 1, $main ) );
        $ypub = $plain( 'ypub6Ww3ibxVfGzLrAH1PNcjyAWenMTbbAosGNB6VvmSEgytSER9azLDWCxoJwW7Ke7icmizBMXrzBx9979FfaHxHcrArf3zbeJJJUZPf663zsP' );
        $this->assertSame( '37VucYSaXLCAsxYyAPfbSi9eh4iEcbShgf', Descriptor::parse( "sh(wpkh($ypub/0/*))" )->addressAt( 0, $main ) );
        $tr = 'xpub6BgBgsespWvERF3LHQu6CnqdvfEvtMcQjYrcRzx53QJjSxarj2afYWcLteoGVky7D3UKDP9QyrLprQ3VCECoY49yfdDEHGCtMMj92pReUsQ';
        $this->assertSame( 'bc1p5cyxnuxmeuwuvkwfem96lqzszd02n6xdcjrs20cac6yqjjwudpxqkedrcr', Descriptor::parse( "tr($tr/0/*)" )->addressAt( 0, $main ) );
    }

    public function testOnlyTheReceiveBranchIsAccepted(): void
    {
        $this->requireGmp();
        $this->assertRejected( static fn () => Descriptor::parse( 'wpkh(' . self::XPUB . '/1/*)' ) );
        $this->assertRejected( static fn () => Descriptor::parse( 'wpkh(' . self::XPUB . '/<1;0>/*)' ) );
        $this->assertRejected( static fn () => Descriptor::parse( 'wpkh(' . self::XPUB . '/<0;2>/*)' ) );
        $this->assertRejected( static fn () => Descriptor::parse( 'wsh(sortedmulti(1,' . self::XPUB . '/0/*,' . self::XPUB2 . '/1/*))' ) );
        $multipath = Descriptor::parse( 'wpkh(' . self::XPUB . '/<0;1>/*)' );
        $short = Descriptor::parse( 'wpkh(' . self::XPUB . '/**)' );
        $net = Network::fromName( Network::MAINNET );
        $explicit = Descriptor::parse( 'wpkh(' . self::XPUB . '/0/*)' );
        $this->assertSame( $explicit->addressAt( 3, $net ), $multipath->addressAt( 3, $net ), 'multipath uses branch 0' );
        $this->assertSame( $explicit->addressAt( 3, $net ), $short->addressAt( 3, $net ), '/** is <0;1>/*' );
    }

    public function testUnsupportedAndUnsafeInputsAreRejectedWithoutLeakingKeys(): void
    {
        $this->requireGmp();
        $xprv = 'xprv9s21ZrQH143K3QTDL4LXw2F7HEK3wJUD2nW2nRk4stbPy6cq3jPPqjiChkVvvNKmPGJxWUtg6LnF5kejMRNNU3TGtRBeJgk33yuGBxrMPHi';
        $wif = '5HueCGU8rMjxEXxiPuD5BDku4MkFqeZyd4dZ1jvhTVqvbTLvyTJ';
        $bad = [
            "wpkh($xprv/0/*)" => $xprv,
            "wpkh($wif)" => $wif,
            'tr(' . self::XPUB . '/0/*,pk(' . self::XPUB2 . '))' => self::XPUB,
            'sh(multi(1,' . self::XPUB . '/0/*,' . self::XPUB2 . '/0/*))' => self::XPUB,
            'wpkh(' . self::XPUB . "/0'/*)" => self::XPUB,
            'wpkh(' . self::XPUB . "/0/*')" => self::XPUB,
            'wpkh(' . self::XPUB . '/0)' => self::XPUB,
            'wpkh(' . self::XPUB . ')' => self::XPUB,
            'addr(1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2)' => '',
            'wsh(and_v(v:pk(' . self::XPUB . '/0/*),older(10)))' => self::XPUB,
            'wpkh(02f9308a019258c31049344f85f89d5229b531c845836f99b08601f113bce036f9)' => '',
        ];
        foreach ( $bad as $descriptor => $secret ) {
            $this->assertRejected( static fn () => Descriptor::parse( $descriptor ), $secret );
        }
    }

    /** Why: the WordPress plugin must refuse to store wallet text with a private key, in whatever layout it was pasted (descriptor, wallet file, JSON). */
    public function testContainsPrivateKeyFindsKeysInAnyTextLayoutAndNotPublicOnes(): void
    {
        $xprv = 'xprv9s21ZrQH143K3QTDL4LXw2F7HEK3wJUD2nW2nRk4stbPy6cq3jPPqjiChkVvvNKmPGJxWUtg6LnF5kejMRNNU3TGtRBeJgk33yuGBxrMPHi';
        $wif = '5HueCGU8rMjxEXxiPuD5BDku4MkFqeZyd4dZ1jvhTVqvbTLvyTJ';
        foreach ( [ $xprv, "wpkh([aabbccdd/84h/0h/0h]$xprv/<0;1>/*)", "name: x\n{\"xprv\": \"$xprv\"}", "note\n$wif\n", $wif ] as $text ) {
            $this->assertTrue( Descriptor::containsPrivateKey( $text ), 'private key not found' );
        }
        foreach ( [ self::XPUB, 'wpkh(' . self::XPUB . '/0/*)#8zl0zxma', "1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2\nbc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4", 'me@example.com', '',
            // Fixed strings chosen so that a fragment between two characters outside base58 (0, l) is 51 characters long and
            // starts with 5/9/c: a splitter on non-base58 characters flags them as WIF keys, a whole-token test must not.
            'tr(0c18f7e6d5c4b3a2918f7e6d5c4b3a2918f7e6d5c4b3a2918f7e04b3a2918f7e)',
            'wsh(sortedmulti(2,023a291095c4b3a2918f7e6d5c4b3a2918f7e6d5c4b3a2918f7e6d5c4b302918f7,036d5c405a2918f7e6d5c4b3a2918f7e6d5c4b3a2918f7e6d5c4b3a291807e6d5c))',
            'bc1qr2jep0czf3cq8wka9v5mr2jepgsh7xd4uytn6zf3cq8wka9v5mr2jepgsh',
            'lno1pgsh7xd4uytn6zf3cq8w0cytn6zf3cq8wka9v5mr2jepgsh7xd4uytn6zf3cq8wka9v5mr2jlgsh7xd4uytn6zf3cq8wka9v5mr2jepgsh7xd4uyt',
        ] as $text ) {
            $this->assertTrue( ! Descriptor::containsPrivateKey( $text ), 'public text flagged as private' );
        }
    }

    public function testNetworkMustMatchKeys(): void
    {
        $this->requireGmp();
        $descriptor = Descriptor::parse( 'wpkh(' . self::XPUB . '/0/*)' );
        $this->assertRejected( static fn () => $descriptor->addressAt( 0, Network::fromName( Network::SIGNET ) ) );
    }
}
