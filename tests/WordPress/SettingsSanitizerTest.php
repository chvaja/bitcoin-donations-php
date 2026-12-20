<?php
declare( strict_types = 1 );

use BitcoinDonationsWp\SettingsSanitizer;

/**
 * Why: the first design stripped tags from the wallet text, which destroys the "<0;1>" of a multipath descriptor and
 * silently breaks the wallet. Also on a network of sites a site administrator must not be able to point the server at
 * an internal host (SSRF) by changing the service address.
 */
final class SettingsSanitizerTest extends TestCase
{
    public function testMultipathDescriptorSurvivesAndControlCharactersAreRemoved(): void
    {
        $descriptor = "wpkh([d34db33f/84h/0h/0h]xpubAAAA/<0;1>/*)#abcdefgh";
        $result = SettingsSanitizer::sanitize( [ 'wallet' => "\x07" . $descriptor . "\r\n" ], null, true );
        $this->assertSame( $descriptor, $result['value']['wallet'] );
        $this->assertSame( [], $result['problems'] );
    }

    public function testTooLongTextIsRefusedAndTheOldValueKept(): void
    {
        $old = [ 'wallet' => 'keep-me' ];
        $result = SettingsSanitizer::sanitize( [ 'wallet' => str_repeat( 'a', 70 * 1024 ) ], $old, true );
        $this->assertSame( 'keep-me', $result['value']['wallet'] );
        $this->assertSame( [ 'wallet_too_long' ], $result['problems'] );
    }

    /**
     * Why: the sanitizer once stored the submitted wallet text even when the core refused it as a private key, so key
     * material could reach the database (wordpress.org review). A refused field keeps its previous value.
     */
    public function testPrivateKeyInAnyWalletOrLightningFieldIsNeverStoredAndThePreviousValueStays(): void
    {
        $xprv = 'xprv9s21ZrQH143K3QTDL4LXw2F7HEK3wJUD2nW2nRk4stbPy6cq3jPPqjiChkVvvNKmPGJxWUtg6LnF5kejMRNNU3TGtRBeJgk33yuGBxrMPHi';
        $old = [ 'wallet' => 'old-wallet', 'addresses' => 'old-list', 'address' => 'old-address', 'lightning_address' => 'old@example.com', 'bolt12_offer' => 'old-offer', 'label' => 'old-label', 'button_text' => 'old-button' ];
        $input = [ 'wallet' => "wpkh($xprv/0/*)", 'addresses' => "x\n$xprv", 'address' => '5HueCGU8rMjxEXxiPuD5BDku4MkFqeZyd4dZ1jvhTVqvbTLvyTJ', 'lightning_address' => $xprv, 'bolt12_offer' => "lno1 $xprv", 'label' => $xprv, 'button_text' => "Donate $xprv" ];
        $result = SettingsSanitizer::sanitize( $input, $old, true );
        foreach ( $old as $key => $value ) {
            $this->assertSame( $value, $result['value'][ $key ] );
            $this->assertTrue( in_array( $key . '_private_key', $result['problems'], true ), $key );
        }
        $this->assertTrue( ! str_contains( json_encode( $result ), 'xprv9s21' ), 'key material must not appear in the result' );
    }

    /** Why: a key saved by a version before the refusal existed must not survive in the stored settings. */
    public function testPrivateKeyAlreadyStoredIsDroppedOnReadAndOnSave(): void
    {
        $xprv = 'xprv9s21ZrQH143K3QTDL4LXw2F7HEK3wJUD2nW2nRk4stbPy6cq3jPPqjiChkVvvNKmPGJxWUtg6LnF5kejMRNNU3TGtRBeJgk33yuGBxrMPHi';
        $stored = [ 'wallet' => $xprv, 'label' => 'Support us' ];
        $this->assertSame( '', SettingsSanitizer::withDefaults( $stored )['wallet'] );
        $this->assertSame( 'Support us', SettingsSanitizer::withDefaults( $stored )['label'] );
        $this->assertSame( '', SettingsSanitizer::sanitize( [ 'network' => 'signet' ], $stored, true )['value']['wallet'] );
    }

    public function testUnknownChoicesAreIgnored(): void
    {
        $result = SettingsSanitizer::sanitize( [ 'network' => 'regtest', 'mode' => 'both' ], [ 'network' => 'signet' ], true );
        $this->assertSame( 'signet', $result['value']['network'] );
        $this->assertSame( 'wallet', $result['value']['mode'] );
    }

    public function testSiteAdministratorOnANetworkCannotChangeTheServiceAddress(): void
    {
        $old = [ 'esplora' => 'default', 'esplora_url' => '' ];
        $input = [ 'esplora' => 'custom', 'esplora_url' => 'http://10.0.0.5/api' ];
        $denied = SettingsSanitizer::sanitize( $input, $old, false );
        $this->assertSame( 'default', $denied['value']['esplora'] );
        $this->assertSame( '', $denied['value']['esplora_url'] );
        $allowed = SettingsSanitizer::sanitize( $input, $old, true );
        $this->assertSame( 'custom', $allowed['value']['esplora'] );
        $this->assertSame( 'http://10.0.0.5/api', $allowed['value']['esplora_url'] );
    }
}
