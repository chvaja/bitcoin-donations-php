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
        return [ new Donations( $config, $http, $clock, null, self::inline( ... ) ), $http, $clock, $dir, $config ];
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

    /**
     * Why: Lightning entries are shown as soon as they are valid, with no confirmation; a stored confirmed list that
     * still carries Lightning entries from an older version keeps working (the extra entries are ignored); an invalid
     * optional entry must not hide the on-chain widget.
     */
    public function testLightningEntriesAreShownWithoutConfirmationAndNeverHideOnChain(): void
    {
        $offer = 'lno1qgsyxjtl6luzd9t3pr62xr7eemp6awnejusgf6gw45q75vcfqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq';
        $keys = [ 'lightning', 'unified_uri', 'unified_qr' ];
        [ , $http, $clock, $dir ] = $this->make();
        $onChain = array_slice( $this->addresses, 0, 3 );
        $at = function ( array $confirmedExtra, array $entries ) use ( $http, $clock, $dir, $onChain ): array {
            $config = new Config( [
                'addresses' => $this->addresses, 'storage_dir' => $dir . '/storage',
                'confirmed_addresses' => [ ...$onChain, ...$confirmedExtra ],
            ] + $entries, $dir );
            $donations = new Donations( $config, $http, $clock );
            $donations->state(); // the check cron would have made; current() itself never waits for one
            return $donations->current()->toArray();
        };
        $entries = [ 'lightning_address' => 'Me@Example.com', 'bolt12_offer' => $offer ];

        $plain = $at( [], $entries );
        $this->assertSame( $this->addresses[0], $plain['address'] );
        $this->assertSame( [], array_diff( $keys, array_keys( $plain ) ), 'entries appear without any confirmation' );

        $old = $at( [ 'me@example.com', $offer ], $entries );
        $this->assertSame( $plain, $old, 'extra entries in a stored list are ignored' );

        $invalid = $at( [], [ 'lightning_address' => 'not an address', 'bolt12_offer' => 'lnbc1xyz' ] );
        $this->assertSame( 'ok', $invalid['status'] );
        $this->assertSame( [], array_intersect( $keys, array_keys( $invalid ) ), 'an invalid Lightning value is left out, the on-chain result stays' );
    }

    /**
     * Why: with one valid and one invalid Lightning entry the setup report once dropped both, so the valid one could
     * not be shown or confirmed; the report is the single source for the CLI, the setup page and the WordPress form.
     */
    public function testSetupReportKeepsTheValidLightningEntryNextToAnInvalidOne(): void
    {
        [ , $http, $clock, , $config ] = $this->make( [ 'lightning_address' => 'Me@Example.com', 'bolt12_offer' => 'lnbc1xyz' ] );
        $report = Setup::inspect( $config, $http, $clock );
        $this->assertSame( 'me@example.com', $report['lightning_address'] );
        $this->assertSame( null, $report['bolt12_offer'] );
        $this->assertTrue( $report['lightning_error'] !== null );
        $this->assertSame( [], $report['pending'], 'Lightning entries are never pending' );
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
        $slowDonations = new Donations( $config, $slow, $clock, null, self::inline( ... ) );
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
        $this->assertSame( null, ( new Donations( $config, $rescanning, $clock, null, self::inline( ... ) ) )->current()->address, 'cut off mid-rescan after the limit moved' );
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
            $d->current();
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
        $d2 = new Donations( new Config( [ 'addresses' => $this->addresses, 'confirmed_addresses' => array_slice( $this->addresses, 0, 3 ), 'storage_dir' => $dir . '/storage' ], $dir ), $http, $clock, null, self::inline( ... ) );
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
        $d = new Donations( $config, $http, $clock, null, self::inline( ... ) );
        $this->assertSame( $list[2], $this->shown( $d ) );
        $this->assertSame( true, Setup::inspect( $config, $http, $clock )['health']['exhausted'] );
    }

    public function testNotConfirmedShowsNothingAndAsksNoService(): void
    {
        [ , $http, $clock, $dir ] = $this->make();
        $config = new Config( [ 'addresses' => $this->addresses, 'storage_dir' => $dir . '/s2' ], $dir );
        $d = new Donations( $config, $http, $clock, null, self::inline( ... ) );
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
        $this->assertTrue( file_exists( $dir . '/storage/state-aaaaaaaaaaaaaaaa.json' ), 'inspecting (a public page may do it) deletes nothing' );
        $d->purgeOtherInstances();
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
        $this->assertSame( Result::ERROR, ( new Donations( $config, $http, $clock, null, self::inline( ... ) ) )->current()->status );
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
        $donations = new Donations( $config, $http, $clock, null, self::inline( ... ) );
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

    /**
     * Why: on a host that cannot answer first (mod_php, CGI) the address silently never moved without cron. The
     * check now runs inside the request, at most once per ttl and within a short budget so a slow service cannot hold
     * the page for long. (The test runner is the CLI, which has no fastcgi_finish_request.)
     */
    public function testWithoutDeferralTheCheckRunsInTheRequestOncePerTtlAndBriefly(): void
    {
        $this->assertTrue( ! Donations::canRunAfterResponse(), 'the runner must be a host without deferral' );
        [ , $http, $clock, , $config ] = $this->make( [], 1.5 );
        $d = new Donations( $config, $http, $clock );
        $this->assertSame( $this->addresses[0], $this->shown( $d ), 'the first request already fills the cache' );
        $this->assertSame( 1, count( $http->calls ) );
        $this->shown( $d );
        $this->assertSame( 1, count( $http->calls ), 'a fresh cache costs no further request' );

        $clock->advance( 61 );
        $http->funded[ $this->addresses[0] ] = [ 1, 0 ];
        $this->assertSame( $this->addresses[1], $this->shown( $d ), 'a stale cache is refreshed in the request and the address moves' );
        $this->assertSame( 3, count( $http->calls ), 'one check per ttl' );

        $clock->advance( 61 );
        foreach ( range( 1, 10 ) as $i ) {
            $http->funded[ $this->addresses[ $i ] ] = [ 1, 0 ];
        }
        $started = $clock->now();
        $d->current();
        $this->assertTrue( $clock->now() - $started <= 3.1, 'the visitor waits only about the inline budget' );
        $this->assertTrue( count( $http->calls ) <= 3 + 2, 'bounded number of calls' );
    }

    public function testCheckOnRequestOffMeansNoCheckInTheRequestEither(): void
    {
        [ , $http, $clock, , $config ] = $this->make( [ 'check_on_request' => false ] );
        $d = new Donations( $config, $http, $clock );
        $this->assertSame( Result::PENDING, $d->current()->status );
        $this->assertSame( 0, count( $http->calls ), 'only refresh (cron) checks' );
    }

    public function testSetupPageCannotBeUsedToHammerTheServiceOrDeleteData(): void
    {
        $this->setUpList();
        $dir = $this->tempDir();
        $config = new Config( [ 'addresses' => $this->addresses, 'storage_dir' => $dir . '/storage' ], $dir );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        $this->assertTrue( $config->setupPageEnabled(), 'open until the addresses are confirmed' );
        for ( $i = 0; $i < 5; $i++ ) {
            $this->assertSame( true, Setup::inspect( $config, $http, $clock )['esplora_test']['ok'] );
        }
        $this->assertSame( 1, count( $http->calls ), 'reloading the page reuses the cached reachability test' );
        $clock->advance( 301 );
        Setup::inspect( $config, $http, $clock );
        $this->assertSame( 2, count( $http->calls ), 'the test is repeated once the cache expired' );

        [ , , , $confirmedDir, $confirmed ] = $this->make();
        $this->assertTrue( ! $confirmed->setupPageEnabled(), 'off by default once confirmed' );
        $explicit = new Config( [ 'addresses' => $this->addresses, 'confirmed_addresses' => array_slice( $this->addresses, 0, 3 ), 'setup_page' => true, 'storage_dir' => $confirmedDir . '/s' ], $confirmedDir );
        $this->assertTrue( $explicit->setupPageEnabled(), 'the owner can switch it on explicitly' );
        $calls = count( $http->calls );
        Setup::inspect( $explicit, $http, $clock );
        $this->assertSame( $calls, count( $http->calls ), 'a confirmed installation is never queried by inspecting' );
    }

    /** Why: the setup page must stay served while the on-chain addresses wait for confirmation, and switch off when they are confirmed whatever Lightning entries exist. */
    public function testSetupPageStaysOpenOnlyWhileTheAddressesAreUnconfirmed(): void
    {
        $this->setUpList();
        $dir = $this->tempDir();
        $onChain = array_slice( $this->addresses, 0, 3 );
        $base = [ 'addresses' => $this->addresses, 'storage_dir' => $dir . '/storage', 'lightning_address' => 'me@example.com' ];
        $pending = new Config( $base, $dir );
        $this->assertTrue( $pending->setupPageEnabled(), 'addresses unconfirmed' );
        $done = new Config( [ 'confirmed_addresses' => $onChain ] + $base, $dir );
        $this->assertTrue( ! $done->setupPageEnabled(), 'confirmed: off, a Lightning entry does not keep it open' );
        $off = new Config( [ 'confirmed_addresses' => $onChain, 'setup_page' => false ] + $base, $dir );
        $this->assertTrue( ! $off->setupPageEnabled(), 'explicit false wins' );
    }

    /**
     * Why: the documentation promises owner-only state files. Under a fully permissive umask and in a directory the owner
     * created with 0777, state and lock files must still be 0600, and a directory the store creates itself 0700.
     * (The write path sets the mask and the mode, each enough alone, so the test guards the combined result.)
     */
    public function testStateFilesAreOwnerOnlyWhateverTheUmask(): void
    {
        [ $d, , , $dir ] = $this->make();
        mkdir( $dir . '/storage', 0777 );
        $previous = umask( 0 );
        try {
            $d->current();
            $d->state();
        } finally {
            umask( $previous );
        }
        $files = glob( $dir . '/storage/*' );
        $this->assertTrue( $files !== [], 'state files exist' );
        foreach ( $files as $file ) {
            $this->assertSame( '0600', substr( sprintf( '%o', fileperms( $file ) ), -4 ), basename( $file ) );
        }

        $own = $dir . '/created-by-the-store';
        $previous = umask( 0 );
        try {
            $this->assertTrue( ( new BitcoinDonations\State\FileStateStore( $own ) )->isUsable() );
        } finally {
            umask( $previous );
        }
        $this->assertSame( '0700', substr( sprintf( '%o', fileperms( $own ) ), -4 ), 'directory created by the store' );
    }

    /**
     * Why: a visitor must never wait for the payment check, yet a stale cache must still get refreshed. The check is
     * handed to the host once per request however often the widget asks, and not at all when the owner turned it off.
     */
    public function testStaleCacheQueuesExactlyOneDeferredCheckAndNoneWhenSwitchedOff(): void
    {
        [ , $http, $clock, , $config ] = $this->make();
        $queue = [];
        $capture = static function ( callable $job ) use ( &$queue ): void {
            $queue[] = $job;
        };
        $d = new Donations( $config, $http, $clock, null, $capture );
        $d->state();
        $this->assertSame( 0, count( $queue ), 'a fresh cache queues nothing' );
        $clock->advance( 61 );
        $calls = count( $http->calls );
        for ( $i = 0; $i < 3; $i++ ) {
            $this->assertSame( $this->addresses[0], $this->shown( $d ), 'the cached address is served' );
        }
        $this->assertSame( $calls, count( $http->calls ), 'the visitor costs no service call' );
        $this->assertSame( 1, count( $queue ), 'one deferred check per request' );
        $http->funded[ $this->addresses[0] ] = [ 1, 0 ];
        $queue[0]();
        $this->assertSame( $this->addresses[1], $this->shown( $d ), 'the deferred check refreshed the state' );
        $this->assertSame( 1, count( $queue ), 'a fresh state queues nothing more' );

        [ , $http2, $clock2, , $off ] = $this->make( [ 'check_on_request' => false ] );
        $queue2 = [];
        $d2 = new Donations( $off, $http2, $clock2, null, static function ( callable $job ) use ( &$queue2 ): void {
            $queue2[] = $job;
        } );
        $d2->state();
        $clock2->advance( 61 );
        $d2->current();
        $this->assertSame( 0, count( $queue2 ), 'check_on_request => false queues nothing' );
    }

    /**
     * Why: the setup page is public. An explicit false must close it even before confirmation.
     */
    public function testExplicitSetupPageSwitchWinsBeforeConfirmation(): void
    {
        $this->setUpList();
        $dir = $this->tempDir();
        $closed = new Config( [ 'addresses' => $this->addresses, 'setup_page' => false, 'storage_dir' => $dir . '/s' ], $dir );
        $this->assertTrue( ! $closed->setupPageEnabled(), 'explicit false wins before confirmation' );
    }

    /** Why: see above; a configuration problem must stay visible to the owner without echoing the pasted key (needs GMP to parse keys). */
    public function testConfigProblemNeverEchoesTheKey(): void
    {
        $this->setUpList();
        $dir = $this->tempDir();
        $this->requireGmp();
        $good = 'xpub661MyMwAqRbcFtXgS5sYJABqqG9YLmC4Q1Rdap9gSE8NqtwybGhePY2gZ29ESFjqJoCu1Rupje8YtGqsefD265TMg7usUDFdp6W1EGMcet8';
        $bad = substr( $good, 0, -1 ) . '9';
        $broken = new Config( [ 'descriptor' => "wpkh($bad/0/*)", 'storage_dir' => $dir . '/s2' ], $dir );
        $this->assertTrue( $broken->setupPageEnabled(), 'a broken configuration keeps the page open for the owner' );
        $clock = new FakeClock();
        $report = Setup::inspect( $broken, new FixtureHttpClient( $clock ), $clock );
        $this->assertTrue( $report['config_error'] !== null, 'the problem is reported' );
        $this->assertTrue( ! str_contains( (string) $report['config_error'], $bad ) && ! str_contains( (string) $report['config_error'], substr( $bad, 4, 40 ) ) && ! str_contains( (string) $report['config_error'], substr( $bad, 4, 12 ) ), 'no key material in the message' );
    }

    /**
     * Why: the reachability test is the only service call a stranger can provoke through the setup page. A request
     * that loses the race for the test must not repeat it, and a damaged cache entry must not be trusted.
     */
    public function testReachabilityTestSkipsWhenBusyAndDistrustsDamagedEntries(): void
    {
        $this->setUpList();
        $dir = $this->tempDir();
        $config = new Config( [ 'addresses' => $this->addresses, 'storage_dir' => $dir . '/storage' ], $dir );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        $store = new BitcoinDonations\State\FileStateStore( $dir . '/storage' );
        $probeId = 'probe-' . ( new Donations( $config, $http, $clock, $store ) )->instanceId();

        $store->isUsable();
        $lock = $store->tryLock( $probeId );
        $this->assertTrue( $lock->isAcquired(), 'another request is running the test' );
        $report = Setup::inspect( $config, $http, $clock, null, $store );
        $this->assertSame( 0, count( $http->calls ), 'no service call while another request tests' );
        $this->assertSame( false, $report['esplora_test']['ok'] );
        $this->assertSame( 'busy', $report['esplora_test']['kind'] );
        $store->unlock( $lock );

        Setup::inspect( $config, $http, $clock, null, $store );
        $this->assertSame( 1, count( $http->calls ), 'the test runs once the lock is free' );

        $clock->advance( 301 );
        $lock = $store->tryLock( $probeId );
        $stale = Setup::inspect( $config, $http, $clock, null, $store );
        $this->assertSame( 1, count( $http->calls ), 'busy with an older valid result: no new call' );
        $this->assertSame( true, $stale['esplora_test']['ok'], 'the older result is shown meanwhile' );
        $store->unlock( $lock );

        $now = (int) $clock->now();
        $tamperedEntries = [
            '{"at":' . $now . ',"ok":"yes","kind":null}',
            '{"at":"now","ok":true}',
            '{"at":' . $now . ',"ok":false,"kind":"<script>"}',
            '{"at":' . $now . ',"ok":false,"kind":123}',
            '{"at":' . ( $now + 100000 ) . ',"ok":true,"kind":null}',
            'garbage',
        ];
        foreach ( $tamperedEntries as $tampered ) {
            $store->save( $probeId, $tampered );
            $before = count( $http->calls );
            $report = Setup::inspect( $config, $http, $clock, null, $store );
            $this->assertSame( $before + 1, count( $http->calls ), 'a damaged or implausible cache entry triggers a new test: ' . $tampered );
            $this->assertTrue( $report['esplora_test']['kind'] === null || preg_match( '/^[a-z0-9_]{1,32}$/', $report['esplora_test']['kind'] ) === 1, 'the reported kind comes from the allowed set' );
        }
    }

    /**
     * Why: the dialog shows the payment description as a line under its title, so only a label the owner really set may
     * reach it; the built-in default "Donation" is generic and must stay out (it is still sent with the on-chain request).
     */
    public function testPaymentDescriptionIsPassedOnlyWhenTheOwnerSetALabel(): void
    {
        [ $d ] = $this->make();
        $this->assertSame( false, array_key_exists( 'description', $d->current()->toArray() ) );
        [ $d ] = $this->make( [ 'label' => ' Cats & Dogs ' ] );
        $this->assertSame( 'Cats & Dogs', $d->current()->toArray()['description'] );
        [ $d ] = $this->make( [ 'label' => '' ] );
        $this->assertSame( false, array_key_exists( 'description', $d->current()->toArray() ) );
    }
}
