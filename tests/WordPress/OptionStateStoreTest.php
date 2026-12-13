<?php
declare( strict_types = 1 );

use BitcoinDonationsWp\OptionStateStore;

/**
 * Why: the lock of the options-based store has no operating system behind it, so its expiry is the only thing that
 * frees it after a crashed request; a lock that never expired would freeze address updates for good. Also the state
 * option holds one instance only: reading it under another id must yield nothing, never another wallet's state.
 */
final class OptionStateStoreTest extends TestCase
{
    public function testExpiredLockIsTakenOverAndAFreshOneIsRespected(): void
    {
        $clock = new FakeClock();
        $store = new OptionStateStore( new MemoryOptions(), $clock );
        $first = $store->tryLock( 'abc' );
        $this->assertTrue( $first->isAcquired(), 'first lock' );
        $this->assertTrue( $store->tryLock( 'abc' )->isHeldByOther(), 'second attempt while held' );
        $clock->advance( OptionStateStore::LOCK_SECONDS + 1 );
        $this->assertTrue( $store->tryLock( 'abc' )->isAcquired(), 'taken over after expiry' );
    }

    public function testStateOfAnotherInstanceIsNotReturned(): void
    {
        $store = new OptionStateStore( new MemoryOptions(), new FakeClock() );
        $store->save( 'old-wallet', '{"v":1}' );
        $this->assertSame( null, $store->load( 'new-wallet' ) );
        $this->assertSame( '{"v":1}', $store->load( 'old-wallet' ) );
    }
}
