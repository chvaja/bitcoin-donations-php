<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Http;

interface HttpClient
{
    /**
     * @throws \RuntimeException on connection failure, TLS failure or timeout
     */
    public function get( string $url, float $timeout ): HttpResponse;
}
