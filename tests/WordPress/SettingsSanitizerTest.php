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
