<?php
declare( strict_types = 1 );

// Builds the static GitHub Pages demo with the real WidgetRenderer from demo/addresses.txt (signet addresses).
// Usage: php tools/render-demo.php <output-dir>

require __DIR__ . '/../autoload.php';

use BitcoinDonations\Config;
use BitcoinDonations\Result;
use BitcoinDonations\Widget\WidgetRenderer;

$out = $argv[1] ?? '';
$list = __DIR__ . '/../demo/addresses.txt';
if ( $out === '' || ! is_file( $list ) ) {
    fwrite( STDERR, "Usage: render-demo.php <output-dir> (needs demo/addresses.txt with signet addresses)\n" );
    exit( 1 );
}
$addresses = BitcoinDonations\Source\ListSource::parseLines( file_get_contents( $list ) );
$config = new Config( [ 'addresses' => $addresses, 'network' => 'signet', 'assets_url' => '.', 'label' => 'Demo donation (signet)' ], __DIR__ );
$widget = WidgetRenderer::render( Result::ok( $config->source()->addressAt( 0 ), $config->label ), $config );

@mkdir( $out . '/vendor', 0755, true );
foreach ( [ 'bitcoin-donations.js', 'bitcoin-donations.css', 'vendor/qrcode.js' ] as $asset ) {
    copy( __DIR__ . '/../public/' . $asset, $out . '/' . $asset );
}
file_put_contents( $out . '/index.html', "<!doctype html>\n<html lang=\"en\"><head><meta charset=\"utf-8\"><title>bitcoin-donations-php signet demo</title></head>\n<body>\n<h1>bitcoin-donations-php demo</h1>\n<p><strong>Signet demo, do not send real bitcoin.</strong> This widget shows a signet (test network) address; coins sent to it on mainnet are lost. The address moving on after a payment is not demonstrated here.</p>\n" . $widget . "</body></html>\n" );
echo "wrote $out/index.html\n";
