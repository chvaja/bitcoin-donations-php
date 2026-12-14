<?php
declare( strict_types = 1 );

use BitcoinDonationsWp\AdminPage;
use BitcoinDonationsWp\SettingsSanitizer;

/**
 * Why: the Lightning rows once posted "lightning-address" / "bolt12-offer" (the hyphenated id was reused as the field
 * name), while the sanitizer reads "lightning_address" / "bolt12_offer". The settings were silently dropped on save
 * and "Settings saved." was still shown. This round-trips the rendered field names through the sanitizer.
 */
final class AdminPageFieldNamesTest extends TestCase
{
    public function testLightningFieldsPostUnderTheKeysTheSanitizerReads(): void
    {
        foreach ( [ 'esc_attr', 'esc_html' ] as $fn ) {
            if ( ! function_exists( $fn ) ) {
                eval( "function $fn( \$text ) { return htmlspecialchars( (string) \$text, ENT_QUOTES ); }" );
            }
        }
        require_once __DIR__ . '/../../wordpress/includes/AdminPage.php';

        $page = ( new ReflectionClass( AdminPage::class ) )->newInstanceWithoutConstructor();
        $row = new ReflectionMethod( AdminPage::class, 'lightningRow' );
        $input = [];
        foreach ( [ 'lightning_address' => 'demo@example.com', 'bolt12_offer' => 'lno1abcdef' ] as $key => $value ) {
            ob_start();
            $row->invoke( $page, $key, 'Title', '', '', 'Help' );
            $html = (string) ob_get_clean();
            $this->assertSame( 1, preg_match( '/<input [^>]*name="bitcoin_donations_settings\[([^\]]+)\]"/', $html, $m ) );
            $input[ $m[1] ] = $value;
        }
        $result = SettingsSanitizer::sanitize( $input, null, true );
        $this->assertSame( 'demo@example.com', $result['value']['lightning_address'] );
        $this->assertSame( 'lno1abcdef', $result['value']['bolt12_offer'] );
    }
}
