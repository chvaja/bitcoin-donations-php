<?php
declare( strict_types = 1 );

// JSON endpoint: a serialisation of BitcoinDonations\Result::toArray(). For third-party integrations;
// the widget itself does not call it.

define( 'BITCOIN_DONATIONS_ENTRY', true );
require __DIR__ . '/bootstrap.php';

header( 'Content-Type: application/json; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );

$config = bd_load_config( $bdConfigPath );
if ( $config === null ) {
    http_response_code( 503 );
    echo '{"v":1,"status":"error"}';
    exit;
}

$result = ( new BitcoinDonations\Donations( $config, BitcoinDonations\default_http_client(), new BitcoinDonations\SystemClock() ) )->current();
http_response_code( $result->isOk() ? 200 : 503 );
header( 'Cache-Control: max-age=' . ( $result->isOk() ? $config->ttl : 0 ) );
echo $result->toJson();
