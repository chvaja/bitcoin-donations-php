<?php
declare( strict_types = 1 );

namespace BitcoinDonations\State;

/** State kept as small files in a directory outside the web root (flock for the lock, rename for atomic writes). */
final class FileStateStore implements StateStore
{
    public function __construct( private readonly string $dir )
    {
    }

    public function isUsable(): bool
    {
        if ( ! is_dir( $this->dir ) && ! @mkdir( $this->dir, 0700, true ) && ! is_dir( $this->dir ) ) {
            return false;
        }
        return is_writable( $this->dir );
    }

    public function directory(): string
    {
        return $this->dir;
    }

    public function load( string $id ): ?string
    {
        $raw = @file_get_contents( $this->statePath( $id ) );
        return $raw === false ? null : $raw;
    }

    public function save( string $id, string $data ): bool
    {
        $path = $this->statePath( $id );
        $tmp = $path . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';
        $previousMask = umask( 0077 );
        $written = @file_put_contents( $tmp, $data );
        umask( $previousMask );
        // Owner-only whatever the umask or the permissions of a directory the owner created.
        if ( $written === false || ! @chmod( $tmp, 0600 ) ) {
            @unlink( $tmp );
            return false;
        }
        if ( ! @rename( $tmp, $path ) ) {
            @unlink( $tmp );
            return false;
        }
        return true;
    }

    public function tryLock( string $id ): LockResult
    {
        $previousMask = umask( 0077 );
        $handle = @fopen( $this->dir . '/refresh-' . $id . '.lock', 'c' );
        umask( $previousMask );
        if ( $handle === false ) {
            return LockResult::unsupported();
        }
        @chmod( $this->dir . '/refresh-' . $id . '.lock', 0600 );
        $wouldBlock = 0;
        if ( flock( $handle, LOCK_EX | LOCK_NB, $wouldBlock ) ) {
            return LockResult::acquired( $handle );
        }
        fclose( $handle );
        return $wouldBlock === 1 ? LockResult::heldByOther() : LockResult::unsupported();
    }

    public function unlock( LockResult $lock ): void
    {
        if ( $lock->isAcquired() && is_resource( $lock->handle ) ) {
            flock( $lock->handle, LOCK_UN );
            fclose( $lock->handle );
        }
    }

    /** Removes state and lock files of other instances (after a confirmed wallet change). */
    public function purgeExcept( string $keepId ): void
    {
        foreach ( glob( $this->dir . '/state-*.json' ) ?: [] as $file ) {
            if ( basename( $file ) !== 'state-' . $keepId . '.json' ) {
                @unlink( $file );
            }
        }
        foreach ( glob( $this->dir . '/refresh-*.lock' ) ?: [] as $file ) {
            if ( basename( $file ) !== 'refresh-' . $keepId . '.lock' ) {
                @unlink( $file );
            }
        }
    }

    private function statePath( string $id ): string
    {
        return $this->dir . '/state-' . $id . '.json';
    }
}
