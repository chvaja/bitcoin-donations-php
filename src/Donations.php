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
    /** Time budget of a check that runs while the visitor waits (hosts that cannot finish a response first). */
    public const INLINE_BUDGET = 2.0;

    private readonly StateStore $store;
    private bool $checkScheduled = false;

    /**
     * @param StateStore|null $store where the state cache lives; defaults to files in the configured storage_dir
     *                               (a host that supplies its own store builds the Config in managed mode)
     * @param callable|null $afterResponse receives the deferred check as a callable when a visitor request finds the
     *                                     state stale; defaults to running it after the response was sent (PHP-FPM
     *                                     and LiteSpeed), otherwise it runs at once within INLINE_BUDGET seconds
     */
    public function __construct(
        private readonly Config $config,
        private readonly HttpClient $http,
        private readonly Clock $clock,
        ?StateStore $store = null,
        private readonly mixed $afterResponse = null
    ) {
        $this->store = $store ?? new FileStateStore( $config->storageDir );
    }

    public function current(): Result
    {
        try {
            if ( ! $this->config->isConfirmed() ) {
                return Result::without( Result::UNCONFIRMED );
            }
            if ( ! $this->config->checksPayments() ) {
                return $this->withoutPaymentCheck();
            }
            $state = $this->cachedState();
        } catch ( ConfigException $e ) {
            return Result::without( Result::ERROR );
        }
        if ( $state !== null && ! $this->isFresh( $state ) && $this->config->checkOnRequest && $this->scheduleCheck() ) {
            $state = $this->cachedState();
        }
        if ( $state === null ) {
            return Result::without( Result::ERROR );
        }
        if ( ! $state['verified'] ) {
            return Result::without( Result::PENDING );
        }
        return Result::ok( $state['address'], $this->config->label, $this->config->usableLightningAddress(), $this->config->usableBolt12Offer(), false, $this->config->shownLabel() );
    }

    /**
     * The fixed address and Lightning-only modes: nothing moves, so there is no state, no storage and no payment-check
     * service. Lightning-only shows nothing when no Lightning entry is valid.
     */
    private function withoutPaymentCheck(): Result
    {
        $lightning = $this->config->usableLightningAddress();
        $offer = $this->config->usableBolt12Offer();
        if ( $this->config->isLightningOnly() ) {
            return $lightning === null && $offer === null ? Result::without( Result::UNCONFIRMED ) : Result::ok( null, $this->config->label, $lightning, $offer, false, $this->config->shownLabel() );
        }
        return Result::ok( (string) $this->config->source()->addressAt( 0 ), $this->config->label, $lightning, $offer, true, $this->config->shownLabel() );
    }

    /** Instance id: first 16 hex chars of sha256 of the address at index 0. */
    public function instanceId(): string
    {
        return substr( hash( 'sha256', (string) $this->config->source()->addressAt( 0 ) ), 0, 16 );
    }

    /**
     * The stored state as it is, possibly stale; never contacts the payment-check service.
     * @return array<string, mixed>|null null when storage is unusable, or when there is nothing to check (see Config::checksPayments())
     */
    public function cachedState(): ?array
    {
        if ( ! $this->config->checksPayments() ) {
            return null;
        }
        return $this->store->isUsable() ? $this->loadValid( $this->store, $this->instanceId() ) : null;
    }

    /** Removes state files of other wallets (file storage only). Owner-side maintenance, never on a visitor request. */
    public function purgeOtherInstances(): void
    {
        if ( $this->config->checksPayments() && $this->store instanceof FileStateStore && $this->store->isUsable() ) {
            $this->store->purgeExcept( $this->instanceId() );
        }
    }

    /** Whether this PHP can finish a response and keep working (PHP-FPM, LiteSpeed). */
    public static function canRunAfterResponse(): bool
    {
        return function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );
    }

    /** @return bool whether the check has already run (a host that runs the callable at once), so the state is new */
    private function scheduleCheck(): bool
    {
        if ( $this->checkScheduled ) {
            return false;
        }
        $this->checkScheduled = true;
        $done = false;
        $job = function ( ?float $budget = null ) use ( &$done ): void {
            try {
                $done = true;
                $this->state( $budget );
            } catch ( \Throwable $e ) {
                error_log( 'bitcoin-donations: deferred payment check failed' );
            } finally {
                $this->checkScheduled = false;
            }
        };
        if ( $this->afterResponse !== null ) {
            ( $this->afterResponse )( $job );
        } elseif ( self::canRunAfterResponse() ) {
            register_shutdown_function( static function () use ( $job ): void {
                ignore_user_abort( true );
                if ( session_status() === PHP_SESSION_ACTIVE ) {
                    session_write_close();
                }
                function_exists( 'fastcgi_finish_request' ) ? fastcgi_finish_request() : litespeed_finish_request();
                $job();
            } );
        } else {
            // mod_php, CGI: no way to answer first. The check runs now, at most once per ttl and within a short budget,
            // so the address keeps moving without cron.
            $job( self::INLINE_BUDGET );
        }
        return $done;
    }

    /**
     * Returns the state refreshed when stale (this is the payment check, which can take several seconds), or null
     * when storage is unusable. Called by `refresh` (cron) and by the deferred check; where a response cannot be
     * finished first, a visitor request calls it with a short budget.
     * @param float|null $budget seconds the check may take; defaults to CHECK_BUDGET
     * @return array<string, mixed>|null
     */
    public function state( ?float $budget = null ): ?array
    {
        if ( ! $this->config->checksPayments() || ! $this->config->isConfirmed() ) {
            return $this->cachedState();
        }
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
            $state = $this->check( $state, $budget ?? self::CHECK_BUDGET );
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
    private function check( array $state, float $budget ): array
    {
        $source = $this->config->source();
        $esplora = new EsploraClient( $this->http, $this->config->esploraUrl() );
        $deadline = $this->clock->now() + $budget;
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
