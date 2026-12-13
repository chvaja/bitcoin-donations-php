<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Http;

/** Fallback transport for hosts without ext-curl; needs allow_url_fopen. */
final class StreamHttpClient implements HttpClient
{
    public function get( string $url, float $timeout ): HttpResponse
    {
        $context = stream_context_create( [
            'http' => [
                'method' => 'GET',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
                'header' => "User-Agent: bitcoin-donations-php\r\n",
            ],
            'ssl' => [ 'verify_peer' => true, 'verify_peer_name' => true ],
        ] );
        $body = @file_get_contents( $url, false, $context, 0, 1048576 );
        if ( $body === false || ! isset( $http_response_header[0] ) ) {
            throw new \RuntimeException( 'http transport failure' );
        }
        if ( ! preg_match( '#^HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m ) ) {
            throw new \RuntimeException( 'http transport failure' );
        }
        return new HttpResponse( (int) $m[1], $body );
    }
}
