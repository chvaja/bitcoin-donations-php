<?php
declare( strict_types = 1 );

/**
 * Builds the WordPress plugin folder: build/<slug>/ from wordpress/ plus the selected files of the core library.
 * This script is the single list of what a release contains and the only writer of the version number.
 *
 * Usage: php tools/build-wordpress-plugin.php <plugin-version> [core-version] [output-dir]
 *
 * - the core library is copied to core/ with its PHP namespace renamed to BitcoinDonationsWp\Core, so the copy never
 *   clashes with another copy of the library loaded by a theme or another plugin;
 * - every PHP file of core/ gets the direct-access guard WordPress requires and a phpcs annotation for the two
 *   patterns of a framework-free library that WordPress coding standards flag (see BD_BUILD_PHPCS);
 * - demo/addresses.txt (public signet test addresses) is copied to data/signet-demo-addresses.txt for the settings page;
 * - the widget's render() (emits stylesheet and script tags) is left out: the plugin enqueues the assets itself;
 * - directly executable files (JSON endpoint, setup page, CLI), tests and tools are not copied, nor are the HTTP
 *   clients and the file state store, which the plugin replaces with WordPress services.
 */

const BD_BUILD_SEMVER = '/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/';

/** Files of the core that the plugin never uses (it has WordPress equivalents). */
const BD_BUILD_SKIP_CORE = [ 'src/Http/CurlHttpClient.php', 'src/Http/StreamHttpClient.php', 'src/State/FileStateStore.php' ];

/**
 * Annotation placed in every core file: exception messages are technical English text free of key material and the
 * plugin escapes them on output (esc_html); error_log() is the core's only diagnostic channel and logs no key material.
 */
const BD_BUILD_PHPCS = '// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the core has no WordPress dependency; messages are escaped by the plugin on output and logs carry no key material';

/**
 * @return string path of the built plugin folder
 * @throws RuntimeException on any problem; nothing half-built is left behind on a bad version
 */
function bd_build_wordpress_plugin( string $repo, string $outDir, string $version, string $coreVersion ): string
{
    if ( preg_match( BD_BUILD_SEMVER, $version ) !== 1 ) {
        throw new RuntimeException( 'plugin version must be a semantic version (for example 1.2.3), got: ' . $version );
    }
    $source = $repo . '/wordpress';
    $slug = bd_build_slug( $source );
    $changelog = bd_build_changelog_section( $source . '/CHANGELOG', $version );

    $target = rtrim( $outDir, '/' ) . '/' . $slug;
    bd_build_remove( $target );
    mkdir( $target, 0755, true );

    foreach ( bd_build_files( $source, [ '.wordpress-org' ] ) as $relative ) {
        bd_build_copy( $source . '/' . $relative, $target . '/' . $relative, bd_build_is_php( $relative ) ? 'plugin' : null );
    }
    bd_build_copy_core( $repo, $target . '/core' );
    // The public signet test addresses behind the settings page's "Try it on signet first" button.
    bd_build_copy( $repo . '/demo/addresses.txt', $target . '/data/signet-demo-addresses.txt', null );

    $main = $target . '/' . $slug . '.php';
    $code = bd_build_strip_template_note( (string) file_get_contents( $main ), '// ' );
    $code = preg_replace( '/^( \* Version:\s+)\S+/m', '${1}' . $version, $code, 1, $count1 );
    $code = preg_replace( "/define\\( 'BITCOIN_DONATIONS_VERSION', '[^']*' \\);/", "define( 'BITCOIN_DONATIONS_VERSION', '" . $version . "' );", $code, 1, $count2 );
    if ( $count1 !== 1 || $count2 !== 1 ) {
        throw new RuntimeException( 'the main file must carry the Version header and the BITCOIN_DONATIONS_VERSION constant' );
    }
    file_put_contents( $main, $code );

    $readme = (string) file_get_contents( $target . '/readme.txt' );
    $readme = bd_build_strip_template_note( $readme, '<!-- ' );
    $readme = strtr( $readme, [ '{{VERSION}}' => $version, '{{CORE_VERSION}}' => $coreVersion, '{{CHANGELOG}}' => $changelog ] );
    file_put_contents( $target . '/readme.txt', $readme );
    bd_build_assert_no_leftovers( $target );
    return $target;
}

/** Removes the one-line note that marks a source file as a template (it starts with TEMPLATE: after $opening); the built file must not carry it. */
function bd_build_strip_template_note( string $text, string $opening ): string
{
    $result = preg_replace( '/^' . preg_quote( $opening, '/' ) . 'TEMPLATE:[^\n]*\R/m', '', $text, -1, $count );
    if ( $count !== 1 ) {
        throw new RuntimeException( 'a template file must carry exactly one TEMPLATE: note line' );
    }
    return (string) $result;
}

/** A release must not carry an unreplaced template marker or the development version string. */
function bd_build_assert_no_leftovers( string $target ): void
{
    foreach ( bd_build_files( $target ) as $relative ) {
        if ( preg_match( '/\.(php|txt|json|md|css|js)$/', $relative ) !== 1 || str_starts_with( $relative, 'core/public/vendor/' ) ) {
            continue;
        }
        $text = (string) file_get_contents( $target . '/' . $relative );
        if ( preg_match( '/\{\{[A-Z_]+\}\}/', $text ) === 1 || str_contains( $text, '0.0.0-dev' ) || str_contains( $text, 'TEMPLATE:' ) ) {
            bd_build_remove( $target );
            throw new RuntimeException( 'unreplaced template marker or development version in ' . $relative );
        }
    }
}

/** The slug is the name of the one main file next to uninstall.php; the text domain must equal it. */
function bd_build_slug( string $source ): string
{
    $mains = array_values( array_filter( glob( $source . '/*.php' ) ?: [], static fn ( string $f ): bool => basename( $f ) !== 'uninstall.php' ) );
    if ( count( $mains ) !== 1 ) {
        throw new RuntimeException( 'expected exactly one main plugin file in wordpress/' );
    }
    $slug = basename( $mains[0], '.php' );
    if ( preg_match( '/^ \* Text Domain:\s+(\S+)/m', (string) file_get_contents( $mains[0] ), $m ) !== 1 || $m[1] !== $slug ) {
        throw new RuntimeException( 'the Text Domain header must equal the file name (slug)' );
    }
    return $slug;
}

function bd_build_changelog_section( string $file, string $version ): string
{
    $text = (string) @file_get_contents( $file );
    if ( preg_match( '/^= ' . preg_quote( $version, '/' ) . ' =\R(.*?)(?=^= |\z)/ms', $text, $m ) !== 1 || trim( $m[1] ) === '' ) {
        throw new RuntimeException( 'wordpress/CHANGELOG has no section for version ' . $version );
    }
    return '= ' . $version . " =\n" . trim( $m[1] );
}

function bd_build_copy_core( string $repo, string $target ): void
{
    require_once $repo . '/autoload.php';
    $files = [ 'autoload.php', 'LICENSE' ];
    foreach ( bd_build_files( $repo . '/src' ) as $relative ) {
        if ( ! in_array( 'src/' . $relative, BD_BUILD_SKIP_CORE, true ) ) {
            $files[] = 'src/' . $relative;
        }
    }
    // The widget's own list of files is the only list of public assets.
    foreach ( BitcoinDonations\Widget\WidgetRenderer::ASSETS as $group ) {
        foreach ( $group as $asset ) {
            $files[] = 'public/' . $asset;
        }
    }
    foreach ( $files as $relative ) {
        bd_build_copy( $repo . '/' . $relative, $target . '/' . $relative, bd_build_is_php( $relative ) ? 'core' : null );
    }
}

/** @return string[] relative paths of all files below $dir, sorted */
function bd_build_files( string $dir, array $skipTop = [] ): array
{
    $out = [];
    $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
    foreach ( $iterator as $file ) {
        $relative = substr( $file->getPathname(), strlen( $dir ) + 1 );
        if ( $file->isFile() && ! in_array( explode( '/', $relative )[0], $skipTop, true ) ) {
            $out[] = $relative;
        }
    }
    sort( $out );
    return $out;
}

function bd_build_is_php( string $relative ): bool
{
    return str_ends_with( $relative, '.php' );
}

/** @param 'core'|'plugin'|null $kind PHP files get the library namespace renamed; core files also get the guard */
function bd_build_copy( string $from, string $to, ?string $kind ): void
{
    if ( ! is_dir( dirname( $to ) ) ) {
        mkdir( dirname( $to ), 0755, true );
    }
    if ( $kind === null ) {
        copy( $from, $to );
        return;
    }
    $code = bd_build_scope_namespace( (string) file_get_contents( $from ) );
    if ( $kind === 'core' ) {
        $code = bd_build_add_guard( $code );
        if ( str_ends_with( $from, '/src/Widget/WidgetRenderer.php' ) ) {
            $code = bd_build_drop_render( $code );
        }
    }
    file_put_contents( $to, $code );
}

function bd_build_scope_namespace( string $code ): string
{
    $code = preg_replace( '/(?<![A-Za-z0-9_])BitcoinDonations(\\\\+)/', 'BitcoinDonationsWp${1}Core${1}', $code );
    return (string) preg_replace( '/^namespace BitcoinDonations;/m', 'namespace BitcoinDonationsWp\\Core;', $code );
}

/** Inserts the direct-access guard right after the namespace line (or the declare line when there is none). */
function bd_build_add_guard( string $code ): string
{
    $guard = "\n\ndefined( 'ABSPATH' ) || exit;\n\n" . BD_BUILD_PHPCS;
    $count = 0;
    $result = preg_replace( '/^(namespace [^;]+;)/m', '${1}' . $guard, $code, 1, $count );
    if ( $count === 0 ) {
        $result = preg_replace( '/^(declare\( strict_types = 1 \);)/m', '${1}' . $guard, $code, 1, $count );
    }
    if ( $count === 0 ) {
        throw new RuntimeException( 'cannot place the direct-access guard' );
    }
    return (string) $result;
}

/** Removes WidgetRenderer::render() (and its doc comment) from the plugin copy. */
function bd_build_drop_render( string $code ): string
{
    $result = preg_replace( '/\n    \/\*\*[^\n]*\*\/\n    public static function render\(.*?\n    \}\n/s', '', $code, 1, $count );
    if ( $count !== 1 ) {
        throw new RuntimeException( 'cannot remove WidgetRenderer::render() from the plugin copy' );
    }
    return (string) $result;
}

function bd_build_remove( string $path ): void
{
    if ( is_link( $path ) || is_file( $path ) ) {
        unlink( $path );
    } elseif ( is_dir( $path ) ) {
        foreach ( array_diff( scandir( $path ), [ '.', '..' ] ) as $name ) {
            bd_build_remove( $path . '/' . $name );
        }
        rmdir( $path );
    }
}

if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
    if ( ! isset( $argv[1] ) ) {
        fwrite( STDERR, "usage: php tools/build-wordpress-plugin.php <plugin-version> [core-version] [output-dir]\n" );
        exit( 2 );
    }
    $repoRoot = dirname( __DIR__ );
    try {
        $built = bd_build_wordpress_plugin( $repoRoot, $argv[3] ?? $repoRoot . '/build', $argv[1], $argv[2] ?? 'development snapshot' );
    } catch ( RuntimeException $e ) {
        fwrite( STDERR, 'build failed: ' . $e->getMessage() . "\n" );
        exit( 1 );
    }
    echo $built . "\n";
}
