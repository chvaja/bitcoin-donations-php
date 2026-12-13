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
     * @return array<string, mixed>
     */
    public static function inspect( Config $config, HttpClient $http, Clock $clock, ?string $documentRoot = null, ?StateStore $store = null ): array
    {
        $out = [
            'config_error' => null, 'addresses' => [], 'description' => null, 'network' => null, 'confirmed' => false,
            'snippet' => null, 'esplora_test' => null, 'warnings' => [], 'health' => null,
        ];
        try {
            $source = $config->source();
            $out['network'] = $config->network()->name;
            $out['description'] = $config->description();
            $out['addresses'] = $config->confirmationAddresses();
            $out['confirmed'] = $config->isConfirmed();
        } catch ( ConfigException $e ) {
            $out['config_error'] = $e->getMessage();
            return $out;
        }

        $out['snippet'] = "'confirmed_addresses' => [\n    '" . implode( "',\n    '", $out['addresses'] ) . "',\n],";
        $store ??= new FileStateStore( $config->storageDir );
        if ( ! $store->isUsable() ) {
            $out['warnings'][] = 'The state storage cannot be created or written; nothing will be shown to visitors.';
        } elseif ( $store instanceof FileStateStore && $documentRoot !== null && self::isInside( $store->directory(), $documentRoot ) ) {
            $out['warnings'][] = 'The storage directory is inside the public web root. Move it outside, or visitors may read it.';
        }

        $donations = new Donations( $config, $http, $clock, $store );
        if ( ! $out['confirmed'] ) {
            $out['esplora_test'] = self::testService( $config, $http, (string) $out['addresses'][0] );
            return $out;
        }
        if ( $store instanceof FileStateStore && $store->isUsable() ) {
            $store->purgeExcept( $donations->instanceId() );
        }
        $out['health'] = self::health( $donations );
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

    /** @return array{working: ?bool, since: ?int, kind: ?string, exhausted: bool} */
    private static function health( Donations $donations ): array
    {
        try {
            $state = $donations->state();
        } catch ( ConfigException $e ) {
            $state = null;
        }
        if ( $state === null ) {
            return [ 'working' => null, 'since' => null, 'kind' => 'storage', 'exhausted' => false ];
        }
        return [
            'working' => $state['error'] === null && $state['checked_at'] > 0 && $state['verified'],
            'since' => $state['error_since'],
            'kind' => $state['error'],
            'exhausted' => $state['exhausted'],
        ];
    }

    private static function isInside( string $dir, string $root ): bool
    {
        $real = realpath( $dir );
        $rootReal = realpath( $root );
        return $real !== false && $rootReal !== false && ( $real === $rootReal || strpos( $real . '/', $rootReal . '/' ) === 0 );
    }
}
