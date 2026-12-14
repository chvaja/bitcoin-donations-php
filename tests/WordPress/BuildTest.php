<?php
declare( strict_types = 1 );

/**
 * Why: the plugin ships a renamed copy of the core. A broken rename, a leftover directly executable endpoint in the
 * public plugin folder, or a missing class would only show after release. The built copy must coexist with the
 * repository's own copy of the core in one process (another plugin or a theme may load that one).
 */
final class BuildTest extends TestCase
{
    private const SCRIPT = <<<'PHP'
<?php
declare( strict_types = 1 );
define( 'ABSPATH', __DIR__ . '/' );
require $argv[1] . '/autoload.php';            // the repository's own copy of the core
require $argv[2] . '/core/autoload.php';       // the copy built into the plugin
foreach ( [ 'Options', 'OptionStateStore' ] as $file ) {
    require $argv[2] . '/includes/' . $file . '.php';
}
use BitcoinDonationsWp\Core as Core;

$http = new class implements Core\Http\HttpClient {
    public int $calls = 0;
    public function get( string $url, float $timeout ): Core\Http\HttpResponse {
        $this->calls++;
        $address = substr( $url, strrpos( $url, '/' ) + 1 );
        return new Core\Http\HttpResponse( 200, json_encode( [ 'address' => $address, 'chain_stats' => [ 'funded_txo_count' => 0, 'tx_count' => 0 ], 'mempool_stats' => [ 'funded_txo_count' => 0, 'tx_count' => 0 ] ] ) );
    }
};
$clock = new class implements Core\Clock {
    public function now(): float { return 1800000000.0; }
};
$options = new class implements BitcoinDonationsWp\Options {
    public array $v = [];
    public function get( string $name ): mixed { return $this->v[ $name ] ?? null; }
    public function add( string $name, mixed $value ): bool { if ( isset( $this->v[ $name ] ) ) { return false; } $this->v[ $name ] = $value; return true; }
    public function update( string $name, mixed $value ): bool { $this->v[ $name ] = $value; return true; }
    public function delete( string $name ): bool { unset( $this->v[ $name ] ); return true; }
};
$addresses = [];
for ( $i = 0; $i < 5; $i++ ) {
    $addresses[] = Core\Address\AddressCodec::encodeP2pkh( hash( 'ripemd160', "address-$i", true ), Core\Network::fromName( 'mainnet' ) );
}
$config = new Core\Config( [ 'addresses' => $addresses, 'confirmed_addresses' => array_slice( $addresses, 0, 3 ) ], '', true );
$donations = new Core\Donations( $config, $http, $clock, new BitcoinDonationsWp\OptionStateStore( $options, $clock ), static function ( callable $job ): void { $job(); } );
$result = $donations->current();
echo json_encode( [
    'status' => $result->status,
    'address' => $result->address === $addresses[0],
    'both_copies' => class_exists( 'BitcoinDonations\Donations' ) && class_exists( 'BitcoinDonationsWp\Core\Donations' ),
] );
PHP;

    private function buildInto( string $out ): string
    {
        require_once __DIR__ . '/../../tools/build-wordpress-plugin.php';
        return bd_build_wordpress_plugin( dirname( __DIR__, 2 ), $out, '1.0.0', 'test' );
    }

    public function testBuiltPluginHasNoDirectEndpointsAndItsRenamedCoreWorksNextToTheOriginal(): void
    {
        $out = $this->tempDir();
        $plugin = $this->buildInto( $out );

        foreach ( [ 'core/public/api.php', 'core/public/setup.php', 'core/bin', 'core/tests', 'core/tools', '.wordpress-org', 'core/src/State/FileStateStore.php' ] as $absent ) {
            $this->assertTrue( ! file_exists( $plugin . '/' . $absent ), "$absent must not be in the plugin" );
        }
        $script = $out . '/check.php';
        file_put_contents( $script, self::SCRIPT );
        $process = proc_open( [ PHP_BINARY, '-d', 'display_errors=1', $script, dirname( __DIR__, 2 ), $plugin ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
        $stdout = stream_get_contents( $pipes[1] );
        $stderr = stream_get_contents( $pipes[2] );
        $this->assertSame( 0, proc_close( $process ), 'subprocess failed: ' . $stdout . $stderr );
        $this->assertSame( [ 'status' => 'ok', 'address' => true, 'both_copies' => true ], json_decode( $stdout, true ) );
    }

    /** Why: a release built from a misspelt or unlisted version would carry a version that wordpress.org and the changelog disagree on. */
    public function testInvalidVersionOrMissingChangelogSectionStopsTheBuild(): void
    {
        require_once __DIR__ . '/../../tools/build-wordpress-plugin.php';
        $out = $this->tempDir();
        foreach ( [ 'v1', '1.0', '9.9.9' ] as $version ) {
            try {
                bd_build_wordpress_plugin( dirname( __DIR__, 2 ), $out, $version, 'test' );
            } catch ( RuntimeException $e ) {
                continue;
            }
            throw new RuntimeException( "version $version should have been refused" );
        }
    }

    /** Why: a release once could have shipped a readme with {{VERSION}} or the development version string, and template markers (TEMPLATE:) once reached a release candidate; the build must refuse them. */
    public function testReleaseWithAnUnreplacedMarkerOrDevelopmentVersionIsRefused(): void
    {
        require_once __DIR__ . '/../../tools/build-wordpress-plugin.php';
        $good = $this->buildInto( $this->tempDir() );
        bd_build_assert_no_leftovers( $good );

        foreach ( [ 'readme.txt' => "Stable tag: {{VERSION}}\n", 'other.txt' => "Version: 0.0.0-dev\n", 'main-plugin.php' => "<?php\n// Version: 0.0.0-dev\n", 'template.txt' => "TEMPLATE: fill in\n" ] as $name => $leftover ) {
            $dir = $this->tempDir();
            mkdir( $dir . '/p' );
            file_put_contents( $dir . '/p/' . $name, $leftover );
            try {
                bd_build_assert_no_leftovers( $dir . '/p' );
            } catch ( RuntimeException $e ) {
                continue;
            }
            throw new RuntimeException( 'a build with a leftover should have been refused' );
        }
    }
}
