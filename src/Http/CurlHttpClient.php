<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Http;

final class CurlHttpClient implements HttpClient
{
    public function get( string $url, float $timeout ): HttpResponse
    {
        $ch = curl_init( $url );
        curl_setopt_array( $ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => max( 100, (int) ( $timeout * 1000 ) ),
            CURLOPT_CONNECTTIMEOUT_MS => max( 100, (int) ( $timeout * 1000 ) ),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'bitcoin-donations-php',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_MAXFILESIZE => 1048576,
        ] );
        $body = curl_exec( $ch );
        $status = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
        $failed = $body === false;
        curl_close( $ch );
        if ( $failed ) {
            throw new \RuntimeException( 'http transport failure' );
        }
        return new HttpResponse( $status, (string) $body );
    }
}
