<?php
declare( strict_types = 1 );

// JSON endpoint: a serialisation of BitcoinDonations\Result::toArray(). The one-line widget script fetches it
// from its own folder. The HTTP response is never cached (works behind a CDN as it is); the payment service is
// still asked at most once per ttl, because the answer is cached in the component's own state.

define( 'BITCOIN_DONATIONS_ENTRY', true );
require __DIR__ . '/bootstrap.php';

header( 'Content-Type: application/json; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Cache-Control: no-store' );

$config = bd_load_config( $bdConfigPath );
if ( $config === null ) {
    http_response_code( 503 );
    echo '{"v":1,"status":"error"}';
    exit;
}

$result = ( new BitcoinDonations\Donations( $config, BitcoinDonations\default_http_client(), new BitcoinDonations\SystemClock() ) )->current();
http_response_code( $result->isOk() ? 200 : 503 );
$data = $result->toArray();
if ( $result->isOk() && $config->texts !== [] ) {
    $data['texts'] = $config->texts; // the owner's own wording; the script prefers it to its built-in table
}
echo json_encode( $data, JSON_UNESCAPED_SLASHES );
