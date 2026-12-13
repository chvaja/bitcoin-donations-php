<?php
declare( strict_types = 1 );

// Minimal dependency-free test runner. Usage: php tests/run.php [filter]
// Set REQUIRE_GMP=1 to make skipped GMP tests fail (used by CI jobs that have GMP).

require __DIR__ . '/../autoload.php';
require __DIR__ . '/lib/TestCase.php';
require __DIR__ . '/lib/SkipException.php';
require __DIR__ . '/lib/TempDir.php';
require __DIR__ . '/lib/FakeClock.php';
require __DIR__ . '/lib/FixtureHttpClient.php';
require __DIR__ . '/lib/MemoryOptions.php';
require __DIR__ . '/lib/TestAddresses.php';

set_error_handler( static function ( int $no, string $msg, string $file, int $line ): bool {
    if ( ! ( error_reporting() & $no ) ) {
        return false;
    }
    throw new ErrorException( $msg, 0, $no, $file, $line );
} );
// error_log() output from the code under test must not pollute the report
$logFile = sys_get_temp_dir() . '/bitcoin-donations-tests-' . getmypid() . '.log';
ini_set( 'error_log', $logFile );
register_shutdown_function( static function () use ( $logFile ): void {
    @unlink( $logFile );
} );

$filter = $argv[1] ?? '';
$passed = $failed = $skipped = 0;
$start = microtime( true );

foreach ( array_merge( glob( __DIR__ . '/*Test.php' ), glob( __DIR__ . '/WordPress/*Test.php' ) ) as $file ) {
    if ( $filter !== '' && stripos( basename( $file ), $filter ) === false ) {
        continue;
    }
    require_once $file;
    $class = basename( $file, '.php' );
    foreach ( get_class_methods( $class ) as $method ) {
        if ( strncmp( $method, 'test', 4 ) !== 0 ) {
            continue;
        }
        $case = new $class();
        try {
            $case->$method();
            $passed++;
        } catch ( SkipException $e ) {
            if ( getenv( 'REQUIRE_GMP' ) === '1' && $e->isGmp ) {
                $failed++;
                echo "FAIL $class::$method — GMP required but unavailable\n";
            } else {
                $skipped++;
                echo "skip $class::$method — {$e->getMessage()}\n";
            }
        } catch ( Throwable $e ) {
            $failed++;
            echo "FAIL $class::$method — " . get_class( $e ) . ': ' . $e->getMessage() . "\n  at " . $e->getFile() . ':' . $e->getLine() . "\n";
        } finally {
            try {
                $case->cleanup();
            } catch ( Throwable $e ) {
                echo "warn cleanup of $class::$method failed: " . $e->getMessage() . "\n";
            }
        }
    }
}

printf( "\npassed: %d, failed: %d, skipped: %d, time: %.1f s\n", $passed, $failed, $skipped, microtime( true ) - $start );
if ( $skipped > 0 ) {
    echo "WARNING: skipped tests did not run here (missing ext-gmp?). The skipped GMP tests cover address derivation.\n";
}
exit( $failed > 0 ? 1 : 0 );
