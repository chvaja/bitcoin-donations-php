<?php
declare( strict_types = 1 );

namespace BitcoinDonations\State;

/**
 * Outcome of StateStore::tryLock(): acquired, held by another process (serve the stored state), or locking is
 * unsupported or failed (carry on without a lock; correctness never depends on it).
 *
 * @internal
 */
final class LockResult
{
    private const ACQUIRED = 'acquired';
    private const HELD = 'held';
    private const UNSUPPORTED = 'unsupported';

    /** @param mixed $handle implementation-private token needed to release the lock */
    private function __construct( private readonly string $state, public readonly mixed $handle = null )
    {
    }

    public static function acquired( mixed $handle = null ): self
    {
        return new self( self::ACQUIRED, $handle );
    }

    public static function heldByOther(): self
    {
        return new self( self::HELD );
    }

    public static function unsupported(): self
    {
        return new self( self::UNSUPPORTED );
    }

    public function isAcquired(): bool
    {
        return $this->state === self::ACQUIRED;
    }

    public function isHeldByOther(): bool
    {
        return $this->state === self::HELD;
    }
}
