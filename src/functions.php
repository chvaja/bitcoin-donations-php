<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

use BitcoinDonations\Http\CurlHttpClient;
use BitcoinDonations\Http\HttpClient;
use BitcoinDonations\Http\StreamHttpClient;
use BitcoinDonations\Widget\WidgetRenderer;

/** Picks curl when available, otherwise the stream transport. */
function default_http_client(): HttpClient
{
    return function_exists( 'curl_init' ) ? new CurlHttpClient() : new StreamHttpClient();
}

/** Loads a Config from an array or a path to a PHP config file. */
function load_config( array|string $config ): Config
{
    return is_array( $config ) ? new Config( $config, getcwd() ?: '.' ) : Config::fromFile( $config );
}

/** Public API: the address to show now, with its bitcoin: URI. */
function donation( array|string $config, ?HttpClient $http = null, ?Clock $clock = null ): Result
{
    try {
        $cfg = load_config( $config );
    } catch ( ConfigException $e ) {
        return Result::without( Result::ERROR );
    }
    return ( new Donations( $cfg, $http ?? default_http_client(), $clock ?? new SystemClock() ) )->current();
}

/** Public API: widget HTML, or an empty string when there is nothing safe to show. */
function widget( array|string $config, ?HttpClient $http = null, ?Clock $clock = null ): string
{
    try {
        $cfg = load_config( $config );
    } catch ( ConfigException $e ) {
        return '';
    }
    $result = ( new Donations( $cfg, $http ?? default_http_client(), $clock ?? new SystemClock() ) )->current();
    return WidgetRenderer::render( $result, $cfg );
}
