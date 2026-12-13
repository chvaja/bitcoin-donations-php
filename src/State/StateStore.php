<?php
declare( strict_types = 1 );

namespace BitcoinDonations\State;

/**
 * Where the rebuildable state cache lives. An implementation only carries bytes and a non-blocking lock;
 * the format and every validity rule of the state belong to Donations, so no implementation can skip or repeat them.
 * The state never holds keys or descriptors.
 *
 * @internal The signature may change in a minor release; only the bundled implementations and host integrations use it.
 */
interface StateStore
{
    /** Whether the store can be read and written at all; when false, nothing is shown to visitors. */
    public function isUsable(): bool;

    /** @return string|null the stored bytes of this instance, or null when there are none */
    public function load( string $id ): ?string;

    /** Replaces the stored bytes of this instance. */
    public function save( string $id, string $data ): bool;

    /** Tries to take the per-instance refresh lock without waiting. */
    public function tryLock( string $id ): LockResult;

    /** Releases a lock obtained from tryLock (a no-op unless it was acquired). */
    public function unlock( LockResult $lock ): void;
}
