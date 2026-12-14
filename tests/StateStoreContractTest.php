<?php
declare( strict_types = 1 );

use BitcoinDonations\Config;
use BitcoinDonations\Donations;
use BitcoinDonations\State\FileStateStore;
use BitcoinDonations\State\StateStore;
use BitcoinDonationsWp\OptionStateStore;

/**
 * Why: Donations keeps the state validation above the StateStore interface, so a second store (WordPress options)
 * must behave exactly like the file store. A store that returned a forged or cut-off state unchecked would show
 * a used address; a lock mistake would hammer the explorer. Every case runs against both implementations.
 */
final class StateStoreContractTest extends TestCase
{
    /** @return array<string, callable(string, FakeClock): StateStore> */
    private function stores(): array
    {
        return [
            'file' => static fn ( string $dir, FakeClock $clock ): StateStore => new FileStateStore( $dir . '/state' ),
            'options' => static fn ( string $dir, FakeClock $clock ): StateStore => new OptionStateStore( new MemoryOptions(), $clock ),
        ];
    }

    /** @return array{0: Donations, 1: FixtureHttpClient, 2: FakeClock, 3: StateStore, 4: string[]} */
    private function make( callable $makeStore ): array
    {
        $addresses = TestAddresses::list();
        $dir = $this->tempDir();
        $config = new Config( [
            'addresses' => $addresses,
            'confirmed_addresses' => array_slice( $addresses, 0, 3 ),
            'storage_dir' => $dir . '/unused',
        ], $dir );
        $clock = new FakeClock();
        $store = $makeStore( $dir, $clock );
        $http = new FixtureHttpClient( $clock );
        return [ new Donations( $config, $http, $clock, $store, self::inline( ... ) ), $http, $clock, $store, $addresses ];
    }

    public function testDamagedOrForgedStateIsRebuiltFromTheBlockchain(): void
    {
        foreach ( $this->stores() as $name => $makeStore ) {
            [ $d, $http, $clock, $store, $addresses ] = $this->make( $makeStore );
            $http->funded[ $addresses[0] ] = [ 1, 0 ];
            $this->assertSame( $addresses[1], $d->current()->address, "$name: first address is skipped as used" );
            $damages = [
                'cut off' => '{"v":1,"index":',
                'index beyond the push limit' => json_encode( [ 'v' => 1, 'index' => 99, 'address' => $addresses[ 5 ], 'last_confirmed_index' => null, 'verified' => true, 'checked_at' => 1, 'error' => null, 'error_since' => null, 'exhausted' => false ] ),
            ];
            foreach ( $damages as $what => $bytes ) {
                $store->save( $d->instanceId(), $bytes );
                $clock->advance( 61 );
                $before = count( $http->calls );
                $this->assertSame( $addresses[1], $d->current()->address, "$name: $what" );
                $this->assertTrue( count( $http->calls ) > $before, "$name: $what is rebuilt by asking the service" );
            }
        }
    }

    public function testRefreshHeldByAnotherProcessServesTheStoredStateWithoutAskingTheService(): void
    {
        foreach ( $this->stores() as $name => $makeStore ) {
            [ $d, $http, $clock, $store, $addresses ] = $this->make( $makeStore );
            $this->assertSame( $addresses[0], $d->current()->address );
            $clock->advance( 61 );
            $http->funded[ $addresses[0] ] = [ 1, 0 ];
            $lock = $store->tryLock( $d->instanceId() );
            $this->assertTrue( $lock->isAcquired(), "$name: lock taken" );
            $before = count( $http->calls );
            $this->assertSame( $addresses[0], $d->current()->address, "$name: stored address while another refresh runs" );
            $this->assertSame( $before, count( $http->calls ), "$name: no request while the lock is held" );
            $store->unlock( $lock );
            $this->assertSame( $addresses[1], $d->current()->address, "$name: refresh runs once the lock is released" );
        }
    }
}
