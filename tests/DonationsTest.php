<?php
declare( strict_types = 1 );

use BitcoinDonations\Config;
use BitcoinDonations\Donations;
use BitcoinDonations\Result;
use BitcoinDonations\Setup;
use BitcoinDonations\State\StateStore;

/**
 * Why: the "advance after payment" model is the core of the product and its errors cost money or hide donations:
 * showing a used address, advancing without limit (wallet gap-limit attack), hanging page views, hammering the
 * explorer on every view, losing state. Uses an address list so it runs without GMP; no network, no real waiting.
 */
final class DonationsTest extends TestCase
{
    /** @var string[] */
    private array $addresses = [];

    protected function setUpList( int $count = 30 ): void
    {
        // deterministic valid mainnet P2PKH addresses
        $this->addresses = [];
        for ( $i = 0; $i < $count; $i++ ) {
            $this->addresses[] = BitcoinDonations\Address\AddressCodec::encodeP2pkh( hash( 'ripemd160', "address-$i", true ), BitcoinDonations\Network::fromName( 'mainnet' ) );
        }
    }

    /** @return array{0: Donations, 1: FixtureHttpClient, 2: FakeClock, 3: string, 4: Config} */
    private function make( array $extra = [], float $secondsPerCall = 0.0 ): array
    {
        $this->setUpList();
        $dir = $this->tempDir();
        $config = new Config( [
            'addresses' => $this->addresses,
            'confirmed_addresses' => array_slice( $this->addresses, 0, 3 ),
            'storage_dir' => $dir . '/storage',
        ] + $extra, $dir );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock, $secondsPerCall );
        return [ new Donations( $config, $http, $clock ), $http, $clock, $dir, $config ];
    }

    private function shown( Donations $donations ): ?string
    {
        return $donations->current()->address;
    }

    public function testStaysOnUnusedAddressAndAdvancesAfterPayment(): void
    {
        [ $d, $http, $clock ] = $this->make();
        $this->assertSame( $this->addresses[0], $this->shown( $d ) );
        $http->funded[ $this->addresses[0] ] = [ 0, 1 ];           // mempool only is enough
        $clock->advance( 61 );
        $this->assertSame( $this->addresses[1], $this->shown( $d ) );
        $http->funded[ $this->addresses[1] ] = [ 1, 0 ];           // confirmed
        $clock->advance( 61 );
        $this->assertSame( $this->addresses[2], $this->shown( $d ) );
    }

    public function testNeverQueriesPerPageview(): void
    {
        [ $d, $http, $clock ] = $this->make();
        $d->current();
        $d->current();
        $this->assertSame( 1, count( $http->calls ), 'two views inside the interval' );
        $clock->advance( 61 );
        $d->current();
        $this->assertSame( 2, count( $http->calls ), 'next view after the interval' );
    }

    public function testSkipsAddressesAlreadyUsedElsewhere(): void
    {
        [ $d, $http ] = $this->make();
        for ( $i = 0; $i < 12; $i++ ) {
            $http->funded[ $this->addresses[ $i ] ] = [ 1, 0 ];
        }
        $this->assertSame( $this->addresses[12], $this->shown( $d ) );
    }

    public function testPushLimitStopsAttackerFromRunningAheadOfTheWallet(): void
    {
        [ $d, $http, $clock ] = $this->make();
        for ( $i = 0; $i < 20; $i++ ) {
            $http->funded[ $this->addresses[ $i ] ] = [ 0, 1 ];   // cheap unconfirmed payments, never mined
        }
        $this->assertSame( $this->addresses[14], $this->shown( $d ), 'stops before the limit of 15' );
        $clock->advance( 61 );
        $this->assertSame( $this->addresses[14], $this->shown( $d ), 'does not move further' );
        $http->funded[ $this->addresses[10] ] = [ 1, 0 ];          // a real, confirmed payment
        $clock->advance( 61 );
        $this->assertSame( $this->addresses[20], $this->shown( $d ), 'limit moves with the confirmed payment' );
    }

    public function testSlowRescanAtTheLimitBacksOffInsteadOfHammeringTheService(): void
    {
        [ $d, $http, $clock, $dir, $config ] = $this->make();
        for ( $i = 0; $i < 20; $i++ ) {
            $http->funded[ $this->addresses[ $i ] ] = [ 0, 1 ];
        }
        $this->assertSame( $this->addresses[14], $this->shown( $d ) );
        $clock->advance( 61 );
        $slow = new FixtureHttpClient( $clock, 1.5 );
        $slow->funded = $http->funded;
        $slowDonations = new Donations( $config, $slow, $clock );
        $slowDonations->current();
        $calls = count( $slow->calls );
        $this->assertTrue( $calls > 0 && $calls <= 3, 'rescan is time limited' );
        $slowDonations->current();
        $this->assertSame( $calls, count( $slow->calls ), 'no new attempt inside the interval after a timed-out rescan' );
    }

    public function testInterruptedRescanNeverLeavesAFundedTipOnDisplay(): void
    {
        [ $d, $http, $clock ] = $this->make();
        for ( $i = 0; $i < 20; $i++ ) {
            $http->funded[ $this->addresses[ $i ] ] = [ 0, 1 ];
        }
        $this->assertSame( $this->addresses[14], $this->shown( $d ) );
        $http->funded[ $this->addresses[3] ] = [ 1, 0 ];        // confirmed meanwhile, so the limit will move
        $clock->advance( 61 );
        $rescanning = new class( $http ) implements BitcoinDonations\Http\HttpClient {
            public int $calls = 0;
            public function __construct( private readonly FixtureHttpClient $inner )
            {
            }
            public function get( string $url, float $timeout ): BitcoinDonations\Http\HttpResponse
            {
                $this->inner->failure = ++$this->calls > 4 ? new RuntimeException( 'x' ) : null;
                return $this->inner->get( $url, $timeout );
            }
        };
        $config = new Config( [ 'addresses' => $this->addresses, 'confirmed_addresses' => array_slice( $this->addresses, 0, 3 ), 'storage_dir' => $this->storageOf( $d ) ], sys_get_temp_dir() );
        $this->assertSame( null, ( new Donations( $config, $rescanning, $clock ) )->current()->address, 'cut off mid-rescan after the limit moved' );
    }

    private function storageOf( Donations $d ): string
    {
        $reflection = new ReflectionProperty( $d, 'config' );
        return $reflection->getValue( $d )->storageDir;
    }

    public function testNothingIsShownBeforeTheFirstSuccessfulCheck(): void
    {
        [ $d, $http, $clock ] = $this->make();
        $http->failure = 500;
        $this->assertSame( Result::PENDING, $d->current()->status );
        $this->assertSame( null, $d->current()->address );
        $http->failure = null;
        $clock->advance( 61 );
        $this->assertSame( Result::OK, $d->current()->status );
    }

    public function testServiceOutageKeepsShowingTheLastVerifiedAddress(): void
    {
        foreach ( [ 500, 429, '{not json', new RuntimeException( 'connection refused' ) ] as $failure ) {
            [ $d, $http, $clock, , $config ] = $this->make();
            $this->assertSame( $this->addresses[0], $this->shown( $d ) );
            $http->failure = $failure;
            $clock->advance( 61 );
            $this->assertSame( $this->addresses[0], $this->shown( $d ), 'during outage' );
            $calls = count( $http->calls );
            $this->shown( $d );
            $this->assertSame( $calls, count( $http->calls ), 'no retry inside the interval' );
            $diag = Setup::inspect( $config, $http, $clock );
            $this->assertSame( false, $diag['health']['working'] );
            $this->assertTrue( $diag['health']['since'] !== null && $diag['health']['kind'] !== null );
            $http->failure = null;
            $clock->advance( 61 );
            $this->assertSame( true, Setup::inspect( $config, $http, $clock )['health']['working'], 'recovered' );
        }
    }

    public function testSlowServiceNeverHoldsAPageViewLongAndNeverShowsUsedAddress(): void
    {
        [ $d, $http, $clock ] = $this->make( [], 1.5 );
        for ( $i = 0; $i < 10; $i++ ) {
            $http->funded[ $this->addresses[ $i ] ] = [ 1, 0 ];
        }
        $started = $clock->now();
        $result = $d->current();
        $this->assertTrue( count( $http->calls ) <= 3, 'bounded number of calls: ' . count( $http->calls ) );
        $this->assertTrue( $clock->now() - $started <= 4.6, 'bounded time' );
        $this->assertSame( null, $result->address, 'a known-used address is never shown while the scan is incomplete' );
        $clock->advance( 1 );
        $d->current();
        $d->current();
        $d->current();
        $this->assertSame( $this->addresses[10], $this->shown( $d ), 'later views continue the scan' );
    }

    public function testConcurrentRefreshIsSkippedWhenLockIsHeld(): void
    {
        [ $d, $http, , $dir ] = $this->make();
        $this->assertSame( $this->addresses[0], $this->shown( $d ) );
        $id = $d->instanceId();
        $clock = new FakeClock( 1_800_000_000.0 + 1000 );
        $d2 = new Donations( new Config( [ 'addresses' => $this->addresses, 'confirmed_addresses' => array_slice( $this->addresses, 0, 3 ), 'storage_dir' => $dir . '/storage' ], $dir ), $http, $clock );
        $holder = fopen( $dir . "/storage/refresh-$id.lock", 'c' );
        flock( $holder, LOCK_EX );
        $calls = count( $http->calls );
        $this->assertSame( $this->addresses[0], $this->shown( $d2 ), 'stored state is served' );
        $this->assertSame( $calls, count( $http->calls ), 'no request while another process refreshes' );
        fclose( $holder );
    }

    public function testDamagedLostOrForgedStateIsRebuiltFromTheBlockchain(): void
    {
        $variants = [
            'truncated' => static fn ( string $good ) => substr( $good, 0, 20 ),
            'index out of range' => static fn ( string $good ) => preg_replace( '/"index":\d+/', '"index":2147483648', $good ),
            'index beyond the limit' => static fn ( string $good ) => preg_replace( '/"index":\d+/', '"index":25', $good ),
            'address mismatch' => static fn ( string $good ) => preg_replace( '/"index":\d+/', '"index":1', $good ),
        ];
        foreach ( $variants as $name => $damage ) {
            [ $d, $http, $clock, $dir ] = $this->make();
            for ( $i = 0; $i < 3; $i++ ) {
                $http->funded[ $this->addresses[ $i ] ] = [ 1, 0 ];
            }
            $this->assertSame( $this->addresses[3], $this->shown( $d ) );
            $file = $dir . '/storage/state-' . $d->instanceId() . '.json';
            file_put_contents( $file, $damage( file_get_contents( $file ) ) );
            $clock->advance( 1 );
            $this->assertSame( $this->addresses[3], $this->shown( $d ), $name );
        }
        [ $d, $http, , $dir ] = $this->make();
        $this->shown( $d );
        unlink( $dir . '/storage/state-' . $d->instanceId() . '.json' );
        $this->assertSame( $this->addresses[0], $this->shown( $d ), 'lost state' );
    }

    public function testExhaustedListKeepsTheLastAddress(): void
    {
        $this->setUpList( 4 );
        $dir = $this->tempDir();
        $list = array_slice( $this->addresses, 0, 3 );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        $config = new Config( [ 'addresses' => $list, 'confirmed_addresses' => $list, 'storage_dir' => $dir ], $dir );
        foreach ( $list as $a ) {
            $http->funded[ $a ] = [ 1, 0 ];
        }
        $d = new Donations( $config, $http, $clock );
        $this->assertSame( $list[2], $this->shown( $d ) );
        $this->assertSame( true, Setup::inspect( $config, $http, $clock )['health']['exhausted'] );
    }

    public function testNotConfirmedShowsNothingAndAsksNoService(): void
    {
        [ , $http, $clock, $dir ] = $this->make();
        $config = new Config( [ 'addresses' => $this->addresses, 'storage_dir' => $dir . '/s2' ], $dir );
        $d = new Donations( $config, $http, $clock );
        $this->assertSame( Result::UNCONFIRMED, $d->current()->status );
        $this->assertSame( 0, count( $http->calls ) );
    }

    public function testOnlyAddressesAreSentToTheService(): void
    {
        [ $d, $http, $clock ] = $this->make();
        $d->current();
        $this->assertTrue( count( $http->calls ) > 0, 'a request was made' );
        foreach ( $http->calls as $url ) {
            $this->assertTrue( (bool) preg_match( '#^https://mempool\.space/api/address/[13][1-9A-HJ-NP-Za-km-z]{25,34}$#', $url ), $url );
        }
    }

    public function testSetupWarnsWhenStorageIsInsideTheWebRootAndCleansOldState(): void
    {
        [ $d, $http, $clock, $dir, $config ] = $this->make();
        $d->current();
        file_put_contents( $dir . '/storage/state-aaaaaaaaaaaaaaaa.json', '{}' );
        $web = Setup::inspect( $config, $http, $clock, $dir );
        $this->assertTrue( $web['warnings'] !== [], 'storage under document root' );
        $this->assertTrue( ! file_exists( $dir . '/storage/state-aaaaaaaaaaaaaaaa.json' ), 'state of an old wallet is removed' );
        $this->assertTrue( file_exists( $dir . '/storage/state-' . $d->instanceId() . '.json' ), 'current state is kept' );
        $outside = Setup::inspect( $config, $http, $clock, $this->tempDir() );
        $this->assertSame( [], $outside['warnings'] );
    }

    public function testUnwritableStorageFailsClosed(): void
    {
        [ , $http, $clock, $dir ] = $this->make();
        file_put_contents( $dir . '/blocker', 'x' );
        $config = new Config( [ 'addresses' => $this->addresses, 'confirmed_addresses' => array_slice( $this->addresses, 0, 3 ), 'storage_dir' => $dir . '/blocker/sub' ], $dir );
        $this->assertSame( Result::ERROR, ( new Donations( $config, $http, $clock ) )->current()->status );
    }

    public function testDescriptorModeAdvancesAndNeverLeaksTheKey(): void
    {
        $this->requireGmp();
        $zpub = 'zpub6rFR7y4Q2AijBEqTUquhVz398htDFrtymD9xYYfG1m4wAcvPhXNfE3EfH1r1ADqtfSdVCToUG868RvUUkgDKf31mGDtKsAYz2oz2AGutZYs';
        $dir = $this->tempDir();
        $values = [ 'xpub' => $zpub, 'storage_dir' => $dir . '/storage' ];
        $source = ( new Config( $values, $dir ) )->source();
        $values['confirmed_addresses'] = [ $source->addressAt( 0 ), $source->addressAt( 1 ), $source->addressAt( 2 ) ];
        $config = new Config( $values, $dir );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        $donations = new Donations( $config, $http, $clock );
        $this->assertSame( 'bc1qcr8te4kr609gcawutmrza0j4xv80jy8z306fyu', $this->shown( $donations ) );
        $http->funded['bc1qcr8te4kr609gcawutmrza0j4xv80jy8z306fyu'] = [ 1, 0 ];
        $clock->advance( 61 );
        $this->assertSame( 'bc1qnjg0jd8228aq7egyzacy8cys3knf9xvrerkf9g', $this->shown( $donations ) );

        $payload = implode( "\n", $http->calls )
            . $donations->current()->toJson()
            . BitcoinDonations\Widget\WidgetRenderer::render( $donations->current(), $config )
            . json_encode( Setup::inspect( $config, $http, $clock ) );
        foreach ( glob( $dir . '/storage/*' ) as $file ) {
            $payload .= file_get_contents( $file );
        }
        $plain = BitcoinDonations\Bip32\ExtendedPublicKey::parse( $zpub )->toPlainString();
        foreach ( [ $zpub, $plain, substr( $zpub, 4, 40 ) ] as $secret ) {
            $this->assertTrue( ! str_contains( $payload, $secret ), 'key material must not leave the server' );
        }
    }
}
