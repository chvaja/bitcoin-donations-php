<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

use BitcoinDonations\Clock;
use BitcoinDonations\State\LockResult;
use BitcoinDonations\State\StateStore;

defined( 'ABSPATH' ) || exit;

/**
 * The core's state cache kept in two WordPress options: the state bytes and a best-effort refresh lock.
 *
 * The state sits in the database, not in files: the uploads folder is public and a state file there would show
 * how many donations were received. One site has one wallet, so one state option is enough; reading it with a
 * different instance id yields nothing and saving overwrites it.
 *
 * The lock deliberately mirrors WP_Upgrader::create_lock() (add_option, with an expiry), which is not loaded on the
 * frontend. It only avoids duplicate refreshes; the core never depends on it for correctness.
 */
final class OptionStateStore implements StateStore
{
    public const STATE_OPTION = 'bitcoin_donations_state';
    public const LOCK_OPTION = 'bitcoin_donations_lock';
    /** A refresh takes at most a few seconds; a lock older than this belongs to a crashed request. */
    public const LOCK_SECONDS = 30;

    public function __construct( private readonly Options $options, private readonly Clock $clock )
    {
    }

    public function isUsable(): bool
    {
        return true;
    }

    public function load( string $id ): ?string
    {
        $stored = $this->options->get( self::STATE_OPTION );
        if ( ! is_array( $stored ) || ( $stored['id'] ?? null ) !== $id || ! is_string( $stored['data'] ?? null ) ) {
            return null;
        }
        return $stored['data'];
    }

    public function save( string $id, string $data ): bool
    {
        return $this->options->update( self::STATE_OPTION, [ 'id' => $id, 'data' => $data ] );
    }

    public function tryLock( string $id ): LockResult
    {
        $now = (int) $this->clock->now();
        $lock = [ 'id' => $id, 'expires' => $now + self::LOCK_SECONDS ];
        if ( $this->options->add( self::LOCK_OPTION, $lock ) ) {
            return LockResult::acquired();
        }
        $existing = $this->options->get( self::LOCK_OPTION );
        if ( $existing === null ) {
            return LockResult::unsupported();
        }
        if ( is_array( $existing ) && is_int( $existing['expires'] ?? null ) && $existing['expires'] > $now ) {
            return LockResult::heldByOther();
        }
        return $this->options->update( self::LOCK_OPTION, $lock ) ? LockResult::acquired() : LockResult::unsupported();
    }

    public function unlock( LockResult $lock ): void
    {
        if ( $lock->isAcquired() ) {
            $this->options->delete( self::LOCK_OPTION );
        }
    }
}
