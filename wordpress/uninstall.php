<?php
/**
 * Removes everything the plugin stored: settings, confirmation, state, lock and the scheduled check (on every site
 * of a network). Deactivating the plugin removes only the scheduled check; settings and state stay.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$bitcoin_donations_options = [ 'bitcoin_donations_settings', 'bitcoin_donations_confirmed', 'bitcoin_donations_attempt', 'bitcoin_donations_state', 'bitcoin_donations_lock' ];

if ( is_multisite() ) {
    $bitcoin_donations_offset = 0;
    do {
        $bitcoin_donations_sites = get_sites( [ 'fields' => 'ids', 'number' => 100, 'offset' => $bitcoin_donations_offset ] );
        foreach ( $bitcoin_donations_sites as $bitcoin_donations_site_id ) {
            switch_to_blog( (int) $bitcoin_donations_site_id );
            wp_clear_scheduled_hook( 'bitcoin_donations_check' );
            foreach ( $bitcoin_donations_options as $bitcoin_donations_name ) {
                delete_option( $bitcoin_donations_name );
            }
            restore_current_blog();
        }
        $bitcoin_donations_offset += 100;
    } while ( count( $bitcoin_donations_sites ) === 100 );
} else {
    wp_clear_scheduled_hook( 'bitcoin_donations_check' );
    foreach ( $bitcoin_donations_options as $bitcoin_donations_name ) {
        delete_option( $bitcoin_donations_name );
    }
}
