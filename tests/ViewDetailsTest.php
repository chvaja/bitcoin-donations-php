<?php
declare( strict_types = 1 );

use BitcoinDonations\Bip21;
use BitcoinDonations\Result;

/**
 * Why: the Lightning tab of the widget once kept showing (and copying, and linking to) the on-chain address, and the
 * note about the changing bitcoin address, because the details under the code did not follow the chosen tab. Which
 * views exist, which one opens first, and which values are displayed, copied and linked per view is non-trivial logic
 * in the browser script, so this test runs the real script under node (skipped when node is missing) and checks
 * values only, never markup or wording.
 */
final class ViewDetailsTest extends TestCase
{
    private const ADDRESS = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';
    private const OFFER = 'lno1qgsyxjtl6luzd9t3pr62xr7eemp6awnejusgf6gw45q75vcfqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq';
    private const LN_ADDRESS = 'donate@example.com';

    /** The data of the widget as api.php delivers it (the keys of Result::toArray()), with the parts switched on or off. */
    private static function data( bool $onchain, bool $lnurl, bool $offer, bool $fixed = false ): array
    {
        $result = Result::ok( $onchain ? self::ADDRESS : null, 'Donation', $lnurl ? self::LN_ADDRESS : null, $offer ? self::OFFER : null, $fixed )->toArray();
        return array_intersect_key( $result, array_flip( [ 'address', 'uri', 'qr', 'lightning', 'lnurl', 'offer', 'fixed' ] ) );
    }

    /** @return array<string, array{views: string[], defaultView: string, details: ?array, qrCopy: ?string}> */
    private function details( array $cases ): array
    {
        $node = trim( (string) shell_exec( 'command -v node' ) );
        if ( $node === '' ) {
            throw new SkipException( 'node not available' );
        }
        $process = proc_open( [ $node, __DIR__ . '/js/view-details.js' ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
        fwrite( $pipes[0], json_encode( [ 'cases' => $cases ], JSON_THROW_ON_ERROR ) );
        fclose( $pipes[0] );
        $out = stream_get_contents( $pipes[1] );
        $err = stream_get_contents( $pipes[2] );
        if ( proc_close( $process ) !== 0 ) {
            throw new RuntimeException( 'node failed: ' . $err );
        }
        $result = [];
        foreach ( json_decode( $out, true, 512, JSON_THROW_ON_ERROR ) as $entry ) {
            $result[ $entry['name'] ] = $entry;
        }
        return $result;
    }

    public function testEachViewCopiesAndLinksOnlyWhatItShows(): void
    {
        $full = self::data( true, true, true );
        $r = $this->details( [
            [ 'name' => 'bitcoin', 'view' => 'bitcoin', 'data' => $full ],
            [ 'name' => 'lnurl', 'view' => 'lnurl', 'data' => $full ],
            [ 'name' => 'bolt12', 'view' => 'bolt12', 'data' => $full ],
        ] );
        $lnurl = Result::ok( self::ADDRESS, 'Donation', self::LN_ADDRESS )->lnurl;

        // Bitcoin: on-chain only, the link is the plain request
        $this->assertSame( [ [ 'kind' => 'bitcoin', 'value' => self::ADDRESS ] ], $r['bitcoin']['details']['rows'] );
        $this->assertSame( Bip21::uri( self::ADDRESS, 'Donation' ), $r['bitcoin']['details']['link'] );
        $this->assertSame( self::ADDRESS, $r['bitcoin']['qrCopy'] );

        // LNURL: one row, the Lightning address; the link and a click on the code are the LNURL; no on-chain value
        $this->assertSame( [ [ 'kind' => 'address', 'value' => self::LN_ADDRESS ] ], $r['lnurl']['details']['rows'] );
        $this->assertSame( 'lightning:' . strtoupper( $lnurl ), $r['lnurl']['details']['link'] );
        $this->assertSame( $lnurl, $r['lnurl']['qrCopy'] );

        // BOLT12: one row, the offer; the link and a click on the code are the offer
        $this->assertSame( [ [ 'kind' => 'offer', 'value' => self::OFFER ] ], $r['bolt12']['details']['rows'] );
        $this->assertSame( 'lightning:' . self::OFFER, $r['bolt12']['details']['link'] );
        $this->assertSame( self::OFFER, $r['bolt12']['qrCopy'] );

    }

    public function testOnlyConfiguredViewsExistAndLightningOpensFirst(): void
    {
        $r = $this->details( [
            [ 'name' => 'all', 'data' => self::data( true, true, true ) ],
            [ 'name' => 'lnurlOnly', 'data' => self::data( false, true, false ) ],
            [ 'name' => 'bolt12Only', 'data' => self::data( false, false, true ) ],
            [ 'name' => 'onchainOnly', 'data' => self::data( true, false, false ) ],
            [ 'name' => 'onchainAndOffer', 'data' => self::data( true, false, true ) ],
        ] );
        $this->assertSame( [ [ 'lnurl', 'bolt12', 'bitcoin' ], 'lnurl' ], [ $r['all']['views'], $r['all']['defaultView'] ] );
        $this->assertSame( [ [ 'lnurl' ], 'lnurl' ], [ $r['lnurlOnly']['views'], $r['lnurlOnly']['defaultView'] ] );
        $this->assertSame( [ [ 'bolt12' ], 'bolt12' ], [ $r['bolt12Only']['views'], $r['bolt12Only']['defaultView'] ] );
        $this->assertSame( [ [ 'bitcoin' ], 'bitcoin' ], [ $r['onchainOnly']['views'], $r['onchainOnly']['defaultView'] ] );
        $this->assertSame( [ [ 'bolt12', 'bitcoin' ], 'bolt12' ], [ $r['onchainAndOffer']['views'], $r['onchainAndOffer']['defaultView'] ] );
    }
}
