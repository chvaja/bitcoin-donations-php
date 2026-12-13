<?php
declare( strict_types = 1 );

// Dependency-free PSR-4 autoloader for namespace BitcoinDonations (maps to src/).
// composer.json loads this same file, so Composer and manual installs behave identically.

spl_autoload_register( static function ( string $class ): void {
    $prefix = 'BitcoinDonations\\';
    if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
        return;
    }
    $relative = substr( $class, strlen( $prefix ) );
    $file = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
    if ( is_file( $file ) ) {
        require $file;
    }
} );

require_once __DIR__ . '/src/functions.php';
