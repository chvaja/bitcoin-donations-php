<?php
// TEMPLATE: the version 0.0.0-dev here and in BITCOIN_DONATIONS_VERSION is a placeholder that tools/build-wordpress-plugin.php replaces when the plugin is built.
/**
 * Plugin Name:       Self-Custody Donations for Bitcoin
 * Plugin URI:        https://github.com/chvaja/bitcoin-donations-php
 * Description:       Bitcoin donations straight to your own wallet. A fresh address for every donor, Lightning too. No BTCPay server, no node, no third party.
 * Version:           0.0.0-dev
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            chvaja
 * Author URI:        https://github.com/chvaja
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       self-custody-donations-for-bitcoin
 * Domain Path:       /languages
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

// The build tool rewrites this line together with the version in the header above.
define( 'BITCOIN_DONATIONS_VERSION', '0.0.0-dev' );

// The bundled copy of the donations library (namespace renamed at build time, so it never clashes with another copy).
require_once __DIR__ . '/core/autoload.php';

foreach ( [ 'Options', 'WpOptions', 'OptionStateStore', 'WpHttpClient', 'SettingsSanitizer', 'Runtime', 'Settings', 'Shortcode', 'Block', 'AdminPage', 'SiteHealth', 'Privacy', 'Plugin' ] as $bitcoin_donations_file ) {
    require_once __DIR__ . '/includes/' . $bitcoin_donations_file . '.php';
}
unset( $bitcoin_donations_file );

( new BitcoinDonationsWp\Plugin( __FILE__ ) )->register();

register_deactivation_hook( __FILE__, static function (): void {
    wp_clear_scheduled_hook( BitcoinDonationsWp\Plugin::CRON_HOOK );
} );
