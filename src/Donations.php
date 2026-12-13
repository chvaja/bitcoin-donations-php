<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

use BitcoinDonations\Esplora\EsploraClient;
use BitcoinDonations\Esplora\EsploraUnavailable;
use BitcoinDonations\Http\HttpClient;
use BitcoinDonations\State\FileStateStore;
use BitcoinDonations\State\StateStore;

/**
 * Facade: config -> address source -> cached state -> Result.
 *
 * Invariant: an address that the payment-check service reported as funded at the last check is never shown,
 * except at the push limit (see Config::PUSH_LIMIT), where staying put is the accepted price of the limit.
 * The state file is a rebuildable cache; the blockchain is the truth.
 */
final class Donations
{
    /** Whole-check time budget in seconds, and the timeout of a single request. */
    public const CHECK_BUDGET = 4.0;
    public const REQUEST_TIMEOUT = 3.0;

    private readonly StateStore $store;

    /**
     * @param StateStore|null $store where the state cache lives; defaults to files in the configured storage_dir
     *                               (a host that supplies its own store builds the Config in managed mode)
     */
    public function __construct(
        private readonly Config $config,
        private readonly HttpClient $http,
        private readonly Clock $clock,
        ?StateStore $store = null
    ) {
        $this->store = $store ?? new FileStateStore( $config->storageDir );
    }

    public function current(): Result
    {
        try {
            if ( ! $this->config->isConfirmed() ) {
                return Result::without( Result::UNCONFIRMED );
            }
            $state = $this->state();
        } catch ( ConfigException $e ) {
            return Result::without( Result::ERROR );
        }
        if ( $state === null ) {
            return Result::without( Result::ERROR );
        }
        if ( ! $state['verified'] ) {
            return Result::without( Result::PENDING );
        }
        return Result::ok( $state['address'], $this->config->label );
    }

    /** Instance id: first 16 hex chars of sha256 of the address at index 0. */
    public function instanceId(): string
    {
        return substr( hash( 'sha256', (string) $this->config->source()->addressAt( 0 ) ), 0, 16 );
    }

    /**
     * Returns the (possibly refreshed) state, or null when storage is unusable.
     * @return array<string, mixed>|null
     */
    public function state(): ?array
    {
        $store = $this->store;
        if ( ! $store->isUsable() ) {
            return null;
        }
        $id = $this->instanceId();
        $state = $this->loadValid( $store, $id );
        if ( $this->isFresh( $state ) ) {
            return $state;
        }
        $lock = $store->tryLock( $id );
        if ( $lock->isHeldByOther() ) {
            return $state;
        }
        try {
            $state = $this->loadValid( $store, $id );
            if ( $this->isFresh( $state ) ) {
                return $state;
            }
            $state = $this->check( $state );
            if ( ! $store->save( $id, json_encode( $state ) ) ) {
                error_log( 'bitcoin-donations: cannot write the state' );
            }
        } finally {
            $store->unlock( $lock );
        }
        return $state;
    }

    /** @param array<string, mixed> $state */
    private function isFresh( array $state ): bool
    {
        $age = $this->clock->now() - $state['checked_at'];
        return $state['checked_at'] > 0 && $age >= 0 && $age < $this->config->ttl;
    }

    /** @return array<string, mixed> */
    private function blankState(): array
    {
        return [
            'v' => 1, 'index' => 0, 'address' => $this->config->source()->addressAt( 0 ), 'last_confirmed_index' => null,
            'verified' => false, 'checked_at' => 0, 'error' => null, 'error_since' => null, 'exhausted' => false,
        ];
    }

    /** @return array<string, mixed> a validated state, or a blank one when the stored data is unusable */
    private function loadValid( StateStore $store, string $id ): array
    {
        $raw = $store->load( $id );
        $s = $raw === null ? null : json_decode( $raw, true );
        if ( ! is_array( $s ) || ( $s['v'] ?? null ) !== 1 ) {
            return $this->blankState();
        }
        $index = $s['index'] ?? null;
        $lc = $s['last_confirmed_index'] ?? null;
        $valid = is_int( $index ) && $index >= 0 && $index < 0x80000000
            && ( $lc === null || ( is_int( $lc ) && $lc >= 0 && $lc < 0x80000000 ) )
            && $index <= ( $lc ?? 0 ) + Config::PUSH_LIMIT - 1
            && is_bool( $s['verified'] ?? null ) && is_bool( $s['exhausted'] ?? null )
            && is_int( $s['checked_at'] ?? null ) && $s['checked_at'] >= 0
            && ( ( $s['error'] ?? null ) === null || ( is_string( $s['error'] ) && preg_match( '/^[a-z0-9_]{1,32}$/', $s['error'] ) === 1 ) )
            && ( ( $s['error_since'] ?? null ) === null || is_int( $s['error_since'] ) );
        if ( ! $valid || $this->config->source()->addressAt( $index ) !== ( $s['address'] ?? null ) ) {
            return $this->blankState();
        }
        return $s + [ 'error' => null, 'error_since' => null ];
    }

    /**
     * Walks forward from the stored index until it finds an address without payments,
     * the push limit, the end of a list, an error, or the time budget.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function check( array $state ): array
    {
        $source = $this->config->source();
        $esplora = new EsploraClient( $this->http, $this->config->esploraUrl() );
        $deadline = $this->clock->now() + self::CHECK_BUDGET;
        $index = $state['index'];
        $confirmed = $state['last_confirmed_index'];
        $verified = $state['verified'];
        $exhausted = false;
        $error = null;
        $outOfTime = false;

        // At the push limit nothing new can be learned from the tip; re-check the addresses behind it, because an
        // earlier payment may have been confirmed since, which moves the limit. The stored index only changes when
        // such a re-check completes.
        $rescan = $index >= ( $confirmed ?? 0 ) + Config::PUSH_LIMIT - 1;
        $pos = $rescan ? ( $confirmed === null ? 0 : $confirmed + 1 ) : $index;

        while ( true ) {
            $remaining = $deadline - $this->clock->now();
            if ( $remaining < 0.1 ) {
                $outOfTime = true;
                break;
            }
            try {
                $stats = $esplora->addressStats( (string) $source->addressAt( $pos ), min( self::REQUEST_TIMEOUT, $remaining ) );
            } catch ( EsploraUnavailable $e ) {
                $error = $e->kind;
                break;
            }
            if ( $stats['funded_chain'] > 0 ) {
                $confirmed = max( $confirmed ?? 0, $pos );
            }
            $stop = $stats['funded_chain'] + $stats['funded_mempool'] === 0;
            $next = $pos + 1;
            $count = $source->count();
            if ( ! $stop && $count !== null && $next >= $count ) {
                $exhausted = true;
                $stop = true;
            }
            if ( ! $stop && $next > ( $confirmed ?? 0 ) + Config::PUSH_LIMIT - 1 ) {
                $stop = true;
            }
            if ( $stop ) {
                $index = $pos;
                $verified = true;
                $rescan = false;
                break;
            }
            $pos = $next;
            if ( ! $rescan ) {
                $index = $pos;
                $verified = false;
            }
        }

        if ( $rescan && $confirmed !== $state['last_confirmed_index'] ) {
            // Interrupted rescan that already raised the limit: the stored tip is no longer known to be unused.
            $verified = false;
        }

        $now = (int) $this->clock->now();
        $errorSince = $state['error_since'];
        if ( $error !== null && $errorSince === null ) {
            $errorSince = $now;
            error_log( 'bitcoin-donations: payment check failed (' . $error . ')' );
        }
        if ( $error === null && ! $outOfTime ) {
            $errorSince = null;
        }
        return [
            'v' => 1,
            'index' => $index,
            'address' => $source->addressAt( $index ),
            'last_confirmed_index' => $confirmed,
            'verified' => $verified,
            'checked_at' => $outOfTime && ! $rescan ? 0 : $now,
            'error' => $outOfTime ? $state['error'] : $error,
            'error_since' => $errorSince,
            'exhausted' => $exhausted || ( $state['exhausted'] && $index === $state['index'] && $error !== null ),
        ];
    }
}
