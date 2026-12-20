<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** Suggested text for the site's privacy policy (Settings -> Privacy). */
final class Privacy
{

    public function register(): void
    {
        add_action( 'admin_init', [ $this, 'addPolicyContent' ] );
    }

    public function addPolicyContent(): void
    {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        $text = __( 'This site shows a bitcoin donation address. Visitors are not tracked: the donation widget sets no cookies, loads nothing from other websites and stores nothing about visitors. The QR code is drawn in the visitor\'s browser.', 'self-custody-donations-for-bitcoin' )
            . "\n\n"
            . __( 'To find out whether the address on display has received a payment, the web server of this site asks a payment-check service (mempool.space unless the site owner chose another one). Only the donation address is sent, at most about once a minute from a background task (WP-cron), not while a visitor loads a page. The service sees the IP address of the web server, not the visitors\' addresses. Because the service answers for each address of one wallet in turn, its operator may be able to link those addresses together. If the site owner presses the "Check Lightning address" button in the settings, the web server also makes one request to the provider of the Lightning address, which sees the IP address of the web server and the address being checked; this never happens on its own or when a visitor loads a page.', 'self-custody-donations-for-bitcoin' );
        wp_add_privacy_policy_content( __( 'Self-Custody Donations for Bitcoin', 'self-custody-donations-for-bitcoin' ), wp_kses_post( wpautop( $text, false ) ) );
    }
}
