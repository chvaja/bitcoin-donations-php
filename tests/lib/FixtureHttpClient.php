<?php
declare( strict_types = 1 );

use BitcoinDonations\Http\HttpClient;
use BitcoinDonations\Http\HttpResponse;

/** Serves Esplora /address/{addr} answers from memory and records every request URL. */
final class FixtureHttpClient implements HttpClient
{
    /** @var string[] */
    public array $calls = [];
    /** @var array<string, array{0: int, 1: int}> address => [ funded chain, funded mempool ] */
    public array $funded = [];
    /** When set, every request fails this way: int = HTTP status, string = raw 200 body, Throwable = thrown. */
    public mixed $failure = null;

    public function __construct( private readonly ?FakeClock $clock = null, private readonly float $secondsPerCall = 0.0 )
    {
    }

    public function get( string $url, float $timeout ): HttpResponse
    {
        $this->calls[] = $url;
        $this->clock?->advance( $this->secondsPerCall );
        if ( $this->failure instanceof Throwable ) {
            throw $this->failure;
        }
        if ( is_int( $this->failure ) ) {
            return new HttpResponse( $this->failure, '{}' );
        }
        if ( is_string( $this->failure ) ) {
            return new HttpResponse( 200, $this->failure );
        }
        $address = substr( $url, strrpos( $url, '/' ) + 1 );
        [ $chain, $mempool ] = $this->funded[ $address ] ?? [ 0, 0 ];
        return new HttpResponse( 200, json_encode( [
            'address' => $address,
            'chain_stats' => [ 'funded_txo_count' => $chain, 'tx_count' => $chain ],
            'mempool_stats' => [ 'funded_txo_count' => $mempool, 'tx_count' => $mempool ],
        ] ) );
    }
}
