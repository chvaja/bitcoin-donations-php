<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

use BitcoinDonations\Http\HttpClient;
use BitcoinDonations\Http\HttpResponse;

defined( 'ABSPATH' ) || exit;

/**
 * The core's HTTP seam on top of the WordPress HTTP API.
 *
 * The user agent is generic on purpose: the WordPress default contains the site address, which would tell the
 * payment-check service whose donation addresses it is asked about. Redirects are not followed and the response
 * size is capped. wp_remote_get() (not the "safe" variant) is used because a self-hosted Esplora instance in a
 * private network is a legitimate setup; on a network of sites only the network administrator may choose that URL.
 */
final class WpHttpClient implements HttpClient
{
    public function get( string $url, float $timeout ): HttpResponse
    {
        $response = wp_remote_get( $url, [
            'timeout' => $timeout,
            'redirection' => 0,
            'sslverify' => true,
            'limit_response_size' => 1048576,
            'user-agent' => 'bitcoin-donations',
            'headers' => [ 'Accept' => 'application/json' ],
        ] );
        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( 'http transport failure' );
        }
        return new HttpResponse( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) );
    }
}
