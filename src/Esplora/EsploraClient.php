<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Esplora;

use BitcoinDonations\Http\HttpClient;

/** Asks an Esplora-compatible service whether an address ever received funds. */
final class EsploraClient
{
    public function __construct( private readonly HttpClient $http, private readonly string $baseUrl )
    {
    }

    /**
     * @return array{funded_chain: int, funded_mempool: int}
     * @throws EsploraUnavailable
     */
    public function addressStats( string $address, float $timeout ): array
    {
        try {
            $response = $this->http->get( $this->baseUrl . '/address/' . rawurlencode( $address ), $timeout );
        } catch ( \Throwable $e ) {
            throw new EsploraUnavailable( 'network' );
        }
        if ( $response->status === 429 ) {
            throw new EsploraUnavailable( 'rate_limited' );
        }
        if ( $response->status !== 200 ) {
            throw new EsploraUnavailable( 'http_' . ( $response->status >= 500 ? '5xx' : 'error' ) );
        }
        $data = json_decode( $response->body, true );
        $chain = $data['chain_stats']['funded_txo_count'] ?? null;
        $mempool = $data['mempool_stats']['funded_txo_count'] ?? null;
        if ( ! is_int( $chain ) || ! is_int( $mempool ) || $chain < 0 || $mempool < 0 ) {
            throw new EsploraUnavailable( 'bad_response' );
        }
        return [ 'funded_chain' => $chain, 'funded_mempool' => $mempool ];
    }
}
