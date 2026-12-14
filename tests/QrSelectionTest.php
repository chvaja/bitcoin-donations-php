<?php
declare( strict_types = 1 );

use BitcoinDonations\Bip21;
use BitcoinDonations\Lightning;

/**
 * Why: the offer length limit has to be derived from what one QR code can really hold, or an accepted offer would
 * vanish from the code (or break the widget); an LNURL code is long too, so the longest Lightning address must fit.
 * The choice is made in the browser script, so this test runs the real script and QR library under node (skipped
 * when node is missing).
 */
final class QrSelectionTest extends TestCase
{
    private const ADDRESS = 'bc1p5cyxnuxmeuwuvkwfem96lqzszd02n6xdcjrs20cac6yqjjwudpxqkedrcr'; // longest mainnet form, 62 characters

    private static function offer( int $length ): string
    {
        return 'lno1' . str_repeat( 'q', $length - 4 );
    }

    /** @return array<string, string> */
    private static function data( int $offerLength ): array
    {
        $address = str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 60 ) . '.' . str_repeat( 'c', 60 ) . '.' . str_repeat( 'd', 60 ) . '.com'; // the longest accepted shape, about 250 characters
        return [
            'address' => self::ADDRESS,
            'uri' => Bip21::uri( self::ADDRESS ),
            'qr' => Bip21::qrPayload( self::ADDRESS ),
            'lightning' => $address,
            'lnurl' => Lightning::lnurl( $address ),
            'offer' => self::offer( $offerLength ),
        ];
    }

    public function testLongestAcceptedOfferAndLightningAddressFitOneCodeAndAnOversizedOfferGivesNoCode(): void
    {
        $max = Lightning::OFFER_MAX_LENGTH;
        $views = $this->pickViews( [
            [ 'name' => 'typical', 'view' => 'bolt12', 'data' => self::data( 660 ) ],
            [ 'name' => 'max', 'view' => 'bolt12', 'data' => self::data( $max ) ],
            [ 'name' => 'oversized', 'view' => 'bolt12', 'data' => self::data( 4000 ) ],
            [ 'name' => 'lnurl', 'view' => 'lnurl', 'data' => self::data( 660 ) ],
            [ 'name' => 'bitcoin', 'view' => 'bitcoin', 'data' => self::data( 660 ) ],
            [ 'name' => 'unknown', 'view' => 'combined', 'data' => self::data( 660 ) ],
        ] );
        $this->assertSame( [ 'typical' => 'bolt12', 'max' => 'bolt12', 'oversized' => null, 'lnurl' => 'lnurl', 'bitcoin' => 'bitcoin', 'unknown' => null ], $views );
    }

    /** @return array<string, ?string> case name => the view the script chose */
    private function pickViews( array $cases ): array
    {
        $node = trim( (string) shell_exec( 'command -v node' ) );
        if ( $node === '' ) {
            throw new SkipException( 'node not available' );
        }
        $process = proc_open( [ $node, __DIR__ . '/js/qr-selection.js' ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
        fwrite( $pipes[0], json_encode( [ 'cases' => $cases ], JSON_THROW_ON_ERROR ) );
        fclose( $pipes[0] );
        $out = stream_get_contents( $pipes[1] );
        $err = stream_get_contents( $pipes[2] );
        if ( proc_close( $process ) !== 0 ) {
            throw new RuntimeException( 'node failed: ' . $err );
        }
        $views = [];
        foreach ( json_decode( $out, true, 512, JSON_THROW_ON_ERROR ) as $entry ) {
            $views[ $entry['name'] ] = $entry['view'];
        }
        return $views;
    }
}
