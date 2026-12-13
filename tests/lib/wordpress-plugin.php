<?php
declare( strict_types = 1 );

// Loads the plugin classes that contain no WordPress calls, so their logic runs without WordPress.
// ABSPATH is defined only to satisfy the direct-access guard at the top of every plugin file.
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', sys_get_temp_dir() . '/' );
}
foreach ( [ 'Options', 'OptionStateStore', 'SettingsSanitizer', 'Runtime' ] as $bdPluginFile ) {
    require_once __DIR__ . '/../../wordpress/includes/' . $bdPluginFile . '.php';
}

// Minimal stand-ins for the two WordPress functions the sanitizer calls (same contract for the inputs the tests use).
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( string $text ): string
    {
        $text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
        return trim( strip_tags( $text ) );
    }
}
if ( ! function_exists( 'wp_parse_url' ) ) {
    function wp_parse_url( string $url, int $component = -1 )
    {
        return parse_url( $url, $component );
    }
}
