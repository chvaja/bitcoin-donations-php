<?php
declare( strict_types = 1 );

use BitcoinDonations\Bip21;
use BitcoinDonations\Result;

/**
 * Why: the URI/QR payload and the JSON shape are contracts other software (and money) depend on:
 * upper-casing a base58 address would send funds to a wrong address; the JSON must never reveal an index or count.
 */
final class ResultContractTest extends TestCase
{
    public function testQrPayloadUppercasesOnlyBech32(): void
    {
        $bech = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';
        $legacy = '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2';
        $this->assertSame( 'bitcoin:' . $bech . '?label=Donation', Bip21::uri( $bech, 'Donation' ) );
        $this->assertSame( 'BITCOIN:' . strtoupper( $bech ) . '?label=Donation', Bip21::qrPayload( $bech, 'Donation' ) );
        $this->assertSame( 'bitcoin:' . $legacy . '?label=Donation', Bip21::qrPayload( $legacy, 'Donation' ) );
        $this->assertSame( 'bitcoin:' . $legacy, Bip21::uri( $legacy ), 'no label, no query' );
    }

    public function testLabelRoundTripsThroughPercentEncoding(): void
    {
        $label = 'Díky & "pozdravy" 100% ?=#';
        $uri = Bip21::uri( '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2', $label );
        $this->assertSame( $label, rawurldecode( substr( $uri, strpos( $uri, '=' ) + 1 ) ) );
    }

    public function testJsonShapeHasNoCountersAndNoAddressUnlessOk(): void
    {
        $ok = Result::ok( '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2', 'Donation' )->toArray();
        $this->assertSame( [ 'v', 'status', 'address', 'uri', 'qr' ], array_keys( $ok ) );
        foreach ( [ Result::PENDING, Result::UNCONFIRMED, Result::ERROR ] as $status ) {
            $this->assertSame( [ 'v' => 1, 'status' => $status ], Result::without( $status )->toArray() );
        }
        $this->assertSame( $ok, json_decode( Result::ok( '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2', 'Donation' )->toJson(), true ) );
    }
}
