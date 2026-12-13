<?php
declare( strict_types = 1 );

// Shared by api.php and setup.php. Locates the component (kept outside the web root) and the configuration.
// Set env BITCOIN_DONATIONS_CONFIG (+ BITCOIN_DONATIONS_LIB), or copy config-path.php.example to config-path.php.

if ( ! defined( 'BITCOIN_DONATIONS_ENTRY' ) ) {
    http_response_code( 404 );
    exit;
}

$bdPaths = is_file( __DIR__ . '/config-path.php' ) ? ( require __DIR__ . '/config-path.php' ) : [];
$bdLibrary = getenv( 'BITCOIN_DONATIONS_LIB' ) ?: ( $bdPaths['library'] ?? dirname( __DIR__ ) );
$bdConfigPath = getenv( 'BITCOIN_DONATIONS_CONFIG' ) ?: ( $bdPaths['config'] ?? '' );

if ( ! is_file( $bdLibrary . '/autoload.php' ) ) {
    http_response_code( 503 );
    header( 'Content-Type: application/json' );
    echo '{"v":1,"status":"error"}';
    exit;
}
require $bdLibrary . '/autoload.php';

/** @return BitcoinDonations\Config|null null when the configuration file cannot be loaded */
function bd_load_config( string $path ): ?BitcoinDonations\Config
{
    try {
        return BitcoinDonations\Config::fromFile( $path );
    } catch ( Throwable $e ) {
        return null;
    }
}
