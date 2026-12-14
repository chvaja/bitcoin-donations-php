<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

use BitcoinDonations\Esplora\EsploraClient;
use BitcoinDonations\Esplora\EsploraUnavailable;
use BitcoinDonations\Http\HttpClient;
use BitcoinDonations\State\FileStateStore;
use BitcoinDonations\State\StateStore;

/**
 * The single place that computes installation diagnostics. The CLI and public/setup.php only format its output.
 */
final class Setup
{
    /**
     * Never changes or deletes anything except the cached reachability result, and reads the payment state only from
     * the cache (a repeated call cannot make the service busy).
     *
     * @param int $probeTtl seconds a reachability result is reused before the service is asked again; 0 asks every time
     * @return array<string, mixed>
     */
    public static function inspect( Config $config, HttpClient $http, Clock $clock, ?string $documentRoot = null, ?StateStore $store = null, int $probeTtl = 300 ): array
    {
        $out = [
            'config_error' => null, 'addresses' => [], 'lightning_address' => null, 'bolt12_offer' => null, 'lightning_error' => null, 'pending' => [], 'digest' => null, 'description' => null, 'network' => null, 'confirmed' => false,
            'snippet' => null, 'script_type_note' => null, 'esplora_test' => null, 'warnings' => [], 'health' => null,
            'mode' => 'rotating',
        ];
        try {
            $out['mode'] = $config->isLightningOnly() ? 'lightning' : ( $config->isFixed() ? 'fixed' : 'rotating' );
            $out['network'] = $config->network()->name;
            $out['description'] = $config->description();
            $out['addresses'] = $config->confirmationAddresses();
            $out['confirmed'] = $config->isConfirmed();
            if ( $config->scriptTypeAssumed() ) {
                $out['script_type_note'] = 'No address type was given for the bare xpub, so Native SegWit (addresses starting with bc1q, or tb1q on a test network) is used, the default of common wallets. If your wallet shows addresses starting with 1, 3 or bc1p instead, set script_type to pkh, sh-wpkh or tr.';
            }
        } catch ( ConfigException $e ) {
            $out['config_error'] = $e->getMessage();
            return $out;
        }

        // An invalid Lightning entry is reported but does not stop the on-chain part.
        $out['lightning_error'] = $config->lightningProblem();
        // Each valid entry is shown as soon as it is configured, whatever the other one looks like.
        $out['lightning_address'] = $config->usableLightningAddress();
        $out['bolt12_offer'] = $config->usableBolt12Offer();
        $out['pending'] = $config->unconfirmedParts();
        $out['digest'] = $config->confirmationDigest();
        $out['snippet'] = "'confirmed_addresses' => [\n    '" . implode( "',\n    '", $out['addresses'] ) . "',\n],";
        if ( ! $config->checksPayments() ) {
            return $out; // a fixed address and Lightning-only never touch storage or the payment-check service
        }
        $store ??= new FileStateStore( $config->storageDir );
        if ( ! $store->isUsable() ) {
            $out['warnings'][] = 'The state storage cannot be created or written; nothing will be shown to visitors.';
        } elseif ( $store instanceof FileStateStore && $documentRoot !== null && self::isInside( $store->directory(), $documentRoot ) ) {
            $out['warnings'][] = 'The storage directory is inside the public web root. Move it outside, or visitors may read it.';
        }

        $donations = new Donations( $config, $http, $clock, $store );
        if ( ! $out['confirmed'] ) {
            $out['esplora_test'] = self::cachedTest( $store, $donations->instanceId(), $clock, $probeTtl, $config, $http, (string) $out['addresses'][0] );
            return $out;
        }
        $out['health'] = self::health( $donations );
        return $out;
    }

    /**
     * The reachability test of the payment-check service before confirmation, cached so that reloading a public
     * page cannot make this server query the service on every request. The result is stored in the state storage
     * under its own id (never read as payment state); file storage removes it with the next purge of old state files.
     *
     * @return array{ok: bool, kind: ?string} kind is 'busy' while another request is running the first test
     */
    private static function cachedTest( StateStore $store, string $instanceId, Clock $clock, int $ttl, Config $config, HttpClient $http, string $address ): array
    {
        if ( ! $store->isUsable() ) {
            return [ 'ok' => false, 'kind' => 'storage' ];
        }
        $id = 'probe-' . $instanceId;
        $cached = json_decode( (string) $store->load( $id ), true );
        $valid = static fn ( $c ): bool => is_array( $c ) && is_int( $c['at'] ?? null ) && is_bool( $c['ok'] ?? null )
            && ( ( $c['kind'] ?? null ) === null || ( is_string( $c['kind'] ) && preg_match( '/^[a-z0-9_]{1,32}$/', $c['kind'] ) === 1 ) );
        $fresh = $valid( $cached ) && $clock->now() - $cached['at'] >= 0 && $clock->now() - $cached['at'] < $ttl;
        if ( $fresh ) {
            return [ 'ok' => $cached['ok'], 'kind' => $cached['kind'] ?? null ];
        }
        $lock = $store->tryLock( $id );
        if ( $lock->isHeldByOther() ) {
            return $valid( $cached ) ? [ 'ok' => $cached['ok'], 'kind' => $cached['kind'] ?? null ] : [ 'ok' => false, 'kind' => 'busy' ];
        }
        try {
            // Another request may have finished the test while this one waited for the lock.
            $again = json_decode( (string) $store->load( $id ), true );
            if ( $valid( $again ) && $clock->now() - $again['at'] >= 0 && $clock->now() - $again['at'] < $ttl ) {
                return [ 'ok' => $again['ok'], 'kind' => $again['kind'] ?? null ];
            }
            $result = self::testService( $config, $http, $address );
            $store->save( $id, json_encode( $result + [ 'at' => (int) $clock->now() ] ) );
        } finally {
            $store->unlock( $lock );
        }
        return $result;
    }

    /**
     * Asks the payment-check service once about the first address, regardless of any cached result (an owner's explicit
     * "test connection"). Only meaningful when Config::checksPayments() is true.
     *
     * @return array{ok: bool, kind: ?string}
     * @throws ConfigException when the configuration cannot be used
     */
    public static function probe( Config $config, HttpClient $http ): array
    {
        return self::testService( $config, $http, (string) $config->confirmationAddresses()[0] );
    }

    /**
     * The owner's explicit "check Lightning address": one LNURL-pay lookup against the domain of the address (see
     * Lightning::check()). A BOLT12 offer has no server to ask, so only its format is reported.
     *
     * @return array{address: ?array{ok: bool, kind: ?string}, offer: ?bool}
     *         address: null when none is configured (a malformed one gives ok false, kind 'format');
     *         offer: null when none is configured, otherwise whether its format is valid
     */
    public static function checkLightning( Config $config, HttpClient $http ): array
    {
        $out = [ 'address' => null, 'offer' => null ];
        try {
            $address = $config->lightningAddress();
            $out['address'] = $address === null ? null : Lightning::check( $http, $address );
        } catch ( ConfigException $e ) {
            $out['address'] = [ 'ok' => false, 'kind' => 'format' ];
        }
        try {
            $out['offer'] = $config->bolt12Offer() === null ? null : true;
        } catch ( ConfigException $e ) {
            $out['offer'] = false;
        }
        return $out;
    }

    /** @return array{ok: bool, kind: ?string} */
    private static function testService( Config $config, HttpClient $http, string $address ): array
    {
        try {
            ( new EsploraClient( $http, $config->esploraUrl() ) )->addressStats( $address, 5.0 );
            return [ 'ok' => true, 'kind' => null ];
        } catch ( EsploraUnavailable $e ) {
            return [ 'ok' => false, 'kind' => $e->kind ];
        }
    }

    /** @return array{working: ?bool, since: ?int, kind: ?string, exhausted: bool, verified: bool, checked_at: int, index: int} */
    private static function health( Donations $donations ): array
    {
        try {
            $state = $donations->cachedState();
        } catch ( ConfigException $e ) {
            $state = null;
        }
        if ( $state === null ) {
            return [ 'working' => null, 'since' => null, 'kind' => 'storage', 'exhausted' => false, 'verified' => false, 'checked_at' => 0, 'index' => 0 ];
        }
        return [
            'working' => $state['error'] === null && $state['checked_at'] > 0 && $state['verified'],
            'since' => $state['error_since'],
            'kind' => $state['error'],
            'exhausted' => $state['exhausted'],
            'verified' => $state['verified'],
            'checked_at' => $state['checked_at'],
            'index' => $state['index'],
        ];
    }

    private static function isInside( string $dir, string $root ): bool
    {
        $real = realpath( $dir );
        $rootReal = realpath( $root );
        return $real !== false && $rootReal !== false && ( $real === $rootReal || strpos( $real . '/', $rootReal . '/' ) === 0 );
    }
}
