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
// Placeholder Lightning values that pass the format checks only: the offer is a repeated bech32 alphabet, not a real
// offer, so no wallet can pay it (the checks are format checks and cannot tell). It is about as long as a real offer
// (640 data characters end on a byte boundary), so that the Lightning tab shows how a long offer is displayed.
$offer = 'lno1' . substr( str_repeat( 'qpzry9x8gf2tvdw0s3jn54khce6mua7l', 21 ), 0, 639 ) . 'q';
$config = new Config( [
    'addresses' => $addresses, 'network' => 'signet', 'assets_url' => '.', 'label' => 'Demo donation (signet)',
    'lightning_address' => 'demo@example.com', 'bolt12_offer' => $offer,
], __DIR__ );
$widget = WidgetRenderer::render( Result::ok( $config->source()->addressAt( 0 ), $config->label, $config->lightningAddress(), $config->bolt12Offer(), false, $config->shownLabel() ), $config );

@mkdir( $out . '/vendor', 0755, true );
foreach ( [ 'bitcoin-donations.js', 'bitcoin-donations.css', 'vendor/qrcode.js' ] as $asset ) {
    copy( __DIR__ . '/../public/' . $asset, $out . '/' . $asset );
}
file_put_contents( $out . '/index.html', "<!doctype html>\n<html lang=\"en\"><head><meta charset=\"utf-8\"><title>bitcoin-donations-php signet demo</title>\n<style>\nbody { font: 16px/1.6 system-ui, -apple-system, \"Segoe UI\", Roboto, sans-serif; max-width: 40rem; margin: 0 auto; padding: 2rem 1.25rem; background: #f7f7f5; color: #1f2328; }\n@media ( prefers-color-scheme: dark ) { body { background: #1c1c1e; color: #e6e6e6; } }\n</style>\n</head>\n<body>\n<h1>bitcoin-donations-php demo</h1>\n<p><strong>Signet demo, do not send real bitcoin.</strong> This widget shows a signet (test network) address; coins sent to it on mainnet are lost. The Lightning address and offer are placeholders and cannot be paid. Click the button to open the dialog. The address moving on after a payment is not demonstrated here.</p>\n" . $widget . "</body></html>\n" );
echo "wrote $out/index.html\n";
