<?php
declare( strict_types = 1 );

// Measures the derivation cost of one page view (3 confirmed addresses + the current one) for a 2-of-3 multisig.
// Not a test. Usage: php tools/bench.php

require __DIR__ . '/../autoload.php';

use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Network;

$data = json_decode( file_get_contents( __DIR__ . '/../tests/fixtures/core/addresses.json' ), true );
foreach ( $data['cases'] as $case ) {
    if ( str_starts_with( $case['descriptor'], 'wsh(sortedmulti' ) && $case['network'] === 'mainnet' ) {
        $text = $case['descriptor'];
        break;
    }
}
$runs = 20;
$start = microtime( true );
for ( $i = 0; $i < $runs; $i++ ) {
    $descriptor = Descriptor::parse( $text );
    foreach ( [ 0, 1, 2, 7 ] as $index ) {
        $descriptor->addressAt( $index, Network::fromName( Network::MAINNET ) );
    }
}
printf( "2-of-3 multisig, 4 addresses per page view: %.1f ms (budget 50 ms)\n", ( microtime( true ) - $start ) / $runs * 1000 );
