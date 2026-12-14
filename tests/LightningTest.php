<?php
declare( strict_types = 1 );

use BitcoinDonations\Bip21;
use BitcoinDonations\Config;
use BitcoinDonations\Lightning;
use BitcoinDonations\Result;

/**
 * Why: the QR code carries one unified request (on-chain address plus BOLT12 offer). Upper-casing a base58 address
 * would send funds to a wrong address; a malformed offer or a Lightning address with the wrong shape would show
 * donors something unpayable; a value echoed in an error message could leak into logs; a Lightning value the owner
 * has not confirmed (or has changed since) must not reach visitors. The old JSON fields (uri, qr) must keep their
 * meaning for existing integrations. The configured widget texts are read by WidgetRenderer, api.php and the
 * WordPress plugin; the plugin once passed English defaults that silenced the built-in translations, so only
 * texts the owner really set (scalar, non-empty, known key) may survive the filter.
 */
final class LightningTest extends TestCase
{
    private const BECH = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';
    private const LEGACY = '1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2';
    private const OFFER = 'lno1qgsyxjtl6luzd9t3pr62xr7eemp6awnejusgf6gw45q75vcfqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq';

    public function testUnifiedRequestKeepsEachBech32StringInOneCaseAndTheParameterNameInLowerCase(): void
    {
        $this->assertSame( 'bitcoin:' . self::BECH . '?lno=' . self::OFFER, Bip21::unifiedUri( self::BECH, self::OFFER ) );
        $this->assertSame( 'BITCOIN:' . strtoupper( self::BECH ) . '?lno=' . strtoupper( self::OFFER ), Bip21::unifiedQrPayload( self::BECH, self::OFFER ) );
        $this->assertSame( 'BITCOIN:' . self::LEGACY . '?lno=' . strtoupper( self::OFFER ), Bip21::unifiedQrPayload( self::LEGACY, self::OFFER ) );
    }

    public function testOptionalFieldsAreAddedAndOldFieldsKeepTheirMeaning(): void
    {
        $plain = Result::ok( self::BECH, 'Donation' )->toArray();
        $full = Result::ok( self::BECH, 'Donation', 'me@example.com', self::OFFER )->toArray();
        foreach ( [ 'v', 'status', 'address', 'uri', 'qr' ] as $key ) {
            $this->assertSame( $plain[ $key ], $full[ $key ], $key . ' is unchanged by the Lightning entries' );
        }
        $this->assertSame( [ 'v', 'status', 'address', 'uri', 'qr', 'lightning', 'lnurl', 'offer', 'unified_uri', 'unified_qr' ], array_keys( $full ) );
        $this->assertSame( 'me@example.com', $full['lightning'] );
        $this->assertSame( [ 'v', 'status', 'address', 'uri', 'qr', 'lightning', 'lnurl' ], array_keys( Result::ok( self::BECH, 'Donation', 'me@example.com' )->toArray() ) );
        $this->assertSame( [ 'v', 'status', 'address', 'uri', 'qr', 'fixed' ], array_keys( Result::ok( self::BECH, 'Donation', null, null, true )->toArray() ) );
        $this->assertSame( [ 'v', 'status', 'lightning', 'lnurl', 'offer' ], array_keys( Result::ok( null, 'Donation', 'me@example.com', self::OFFER )->toArray() ), 'Lightning only: no on-chain fields' );
    }

    /**
     * Why: the LNURL QR code is the widest-supported way to pay a Lightning address, and a wrong bech32 string or URL
     * would send donors to nowhere. The vector is the one of LUD-01 (checked outside this code); the URL rule is LUD-16.
     */
    public function testLnurlIsTheBech32OfTheLud16Url(): void
    {
        $vector = 'LNURL1DP68GURN8GHJ7UM9WFMXJCM99E3K7MF0V9CXJ0M385EKVCENXC6R2C35XVUKXEFCV5MKVV34X5EKZD3EV56NYD3HXQURZEPEXEJXXEPNXSCRVWFNV9NXZCN9XQ6XYEFHVGCXXCMYXYMNSERXFQ5FNS';
        $this->assertSame( strtolower( $vector ), Lightning::lnurlEncode( 'https://service.com/api?q=3fc3645b439ce8e7f2553a69e5267081d96dcd340693afabe04be7b0ccd178df' ) );
        $this->assertSame( 'https://example.com/.well-known/lnurlp/me.name+tip', Lightning::lnurlpUrl( 'me.name+tip@example.com' ) );
        $this->assertSame( Lightning::lnurlEncode( 'https://sub.example.com/.well-known/lnurlp/me' ), Lightning::lnurl( 'me@sub.example.com' ) );
    }

    public function testAddressIsNormalizedOrRejectedWithoutEchoingTheValue(): void
    {
        $this->assertSame( 'me.name+tip@sub.example.com', Lightning::normalizeAddress( '  Me.Name+tip@Sub.Example.COM ' ) );

        $lookalike = "me@exampl\u{0435}.com"; // Cyrillic e
        foreach ( [ 'plainname', 'a@b', 'a@@example.com', '@example.org', 'a b@example.com', 'a@exa_mple.com', 'a@example.123', 'a@-example.com', 'lightning:a@example.com', $lookalike, "a\x07b@example.com", "a@exa\x00mple.com", 'ä@example.com', "a\n@example.com", "a@ex\n.com", "a@example.com\n.com", "a@example.c\nom" ] as $bad ) {
            $this->assertRejected( fn () => Lightning::normalizeAddress( $bad ), $bad );
        }
        $canaryAddress = 'canary7x bad@canary7x-example.invalid';
        $canaryDomain = 'canary7x@canary7x_example.invalid';
        foreach ( [ $canaryAddress, $canaryDomain ] as $canary ) {
            $this->assertNoLeak( $this->assertRejected( fn () => Lightning::normalizeAddress( $canary ) ), $canary );
        }
    }

    public function testOfferIsNormalizedOrRejectedWithoutEchoingTheValue(): void
    {
        $this->assertSame( self::OFFER, Lightning::normalizeOffer( strtoupper( self::OFFER ) ) );
        $mixed = substr( self::OFFER, 0, 20 ) . strtoupper( substr( self::OFFER, 20, 5 ) ) . substr( self::OFFER, 25 );
        $badOffers = [ 'lnbc1' . substr( self::OFFER, 4 ), 'lno1qq', 'lno1' . str_repeat( 'q', Lightning::OFFER_MAX_LENGTH - 3 ), $mixed, substr( self::OFFER, 0, 30 ) . 'b' . substr( self::OFFER, 31 ), 'lno1 qgsyxjtl6luzd9t3pr62xr7eemp6awnejusgf6gw45q75vcfqq' ];
        foreach ( $badOffers as $bad ) {
            $this->assertRejected( fn () => Lightning::normalizeOffer( $bad ), $bad );
        }
        // 'b' is not in the bech32 alphabet; the canary segment is made of valid characters, so only an echo could leak it
        $canaryOffer = 'lno1qgsyxjtl6luzd9t3pr62xrcanary7xbcanary7xqqqqqqqqqqqqqqqqqqqqqqqqq';
        $message = $this->assertRejected( fn () => Lightning::normalizeOffer( $canaryOffer ) );
        $this->assertNoLeak( $message, $canaryOffer );
        $this->assertNoLeak( $message, 'lno1qgsyxjtl6luzd9t3pr62xrcanary7xb' );
        $message = $this->assertRejected( fn () => Lightning::normalizeOffer( substr( self::OFFER, 0, 30 ) . 'b' . substr( self::OFFER, 31 ) ) );
        $this->assertSame( 1, preg_match( '/character (\d+) /', $message, $found ), 'the message names the position of the bad character' );
        $this->assertSame( 31, (int) $found[1] );
    }

    public function testOfferThatIsCutOffIsRejected(): void
    {
        $this->assertRejected( fn () => Lightning::normalizeOffer( substr( self::OFFER, 0, -2 ) ), self::OFFER );
        $this->assertRejected( fn () => Lightning::normalizeOffer( substr( self::OFFER, 0, -1 ) . 'p' ), self::OFFER );
    }

    /** The message may name a kind and a position, but no part of the value (checked on whole value and on fragments). */
    private function assertNoLeak( string $message, string $value ): void
    {
        foreach ( [ $value, substr( $value, 0, 8 ), substr( $value, -8 ), 'canary7x' ] as $fragment ) {
            $this->assertTrue( ! str_contains( $message, $fragment ), 'the error message must not contain the value or part of it' );
        }
    }

    public function testConfigKeepsOnlyUsableTexts(): void
    {
        $dir = $this->tempDir();
        $texts = [ 'title' => 'Support us', 'copy' => '', 'hint' => [ 'x' ], 'open' => null, 'unknown' => 'x', 'copied' => 5, 'bitcoin' => false ];
        $config = new Config( [ 'addresses' => [ self::BECH ], 'texts' => $texts ], $dir );
        $this->assertSame( [ 'title' => 'Support us', 'copied' => '5' ], $config->texts );
        $this->assertSame( [], ( new Config( [ 'addresses' => [ self::BECH ] ], $dir ) )->texts );
        $this->assertSame( [], ( new Config( [ 'addresses' => [ self::BECH ], 'texts' => 'x' ], $dir ) )->texts );
    }

    public function testConfigRejectsBadEntriesAndKeepsGoodOnes(): void
    {
        $dir = $this->tempDir();
        $base = [ 'addresses' => [ self::BECH ], 'storage_dir' => $dir . '/storage' ];
        $good = new Config( $base + [ 'lightning_address' => 'Me@Example.com', 'bolt12_offer' => strtoupper( self::OFFER ) ], $dir );
        $this->assertSame( 'me@example.com', $good->lightningAddress() );
        $this->assertSame( self::OFFER, $good->bolt12Offer() );
        $none = new Config( $base + [ 'lightning_address' => '', 'bolt12_offer' => '' ], $dir );
        $this->assertSame( null, $none->lightningAddress() );
        $this->assertSame( null, $none->bolt12Offer() );
        // an invalid optional value is left out instead of hiding the on-chain part
        $bad = new Config( $base + [ 'bolt12_offer' => 'lnurl1abc', 'lightning_address' => 'nope' ], $dir );
        $this->assertRejected( fn () => $bad->bolt12Offer() );
        $this->assertRejected( fn () => $bad->lightningAddress() );
        $this->assertTrue( $bad->lightningProblem() !== null );
        $this->assertSame( self::BECH, $bad->source()->addressAt( 0 ) );
        $this->assertSame( null, $bad->usableLightningAddress() );
        $this->assertSame( null, $bad->usableBolt12Offer() );
    }

    /**
     * Why: the owner's "check Lightning address" button tells the owner whether donors can pay the address, so what
     * counts as a valid LNURL-pay answer (LUD-06) must be exact: wrong tag, missing callback or impossible limits must
     * be reported as such, an error reply or a failing transport must never read as success, and the request must be
     * the LUD-16 URL of the address (HTTPS, well-known path, lower-case name).
     */
    public function testLnurlPayCheckJudgesTheAnswerOfTheDomain(): void
    {
        $valid = [ 'tag' => 'payRequest', 'callback' => 'https://example.com/cb', 'minSendable' => 1000, 'maxSendable' => 100000000 ];
        $http = new class implements BitcoinDonations\Http\HttpClient {
            public array $urls = [];
            public int $status = 200;
            public string $body = '';
            public ?\Throwable $fail = null;
            public function get( string $url, float $timeout ): BitcoinDonations\Http\HttpResponse
            {
                $this->urls[] = $url;
                if ( $this->fail !== null ) {
                    throw $this->fail;
                }
                return new BitcoinDonations\Http\HttpResponse( $this->status, $this->body );
            }
        };
        $kind = function ( array|string $answer, int $status = 200 ) use ( $http ): ?string {
            $http->status = $status;
            $http->body = is_array( $answer ) ? json_encode( $answer ) : $answer;
            return Lightning::check( $http, 'me@example.com' )['kind'];
        };
        $this->assertSame( null, $kind( $valid ) );
        $this->assertSame( [ 'https://example.com/.well-known/lnurlp/me' ], $http->urls );
        $this->assertSame( 'http_status', $kind( $valid, 404 ) );
        $this->assertSame( 'http_error', $kind( $valid, 500 ) );
        $this->assertSame( 'http_error', $kind( $valid, 403 ) );
        $this->assertSame( 'http_redirect', $kind( $valid, 301 ) );
        $this->assertSame( 'http_redirect', $kind( $valid, 302 ) );
        $this->assertSame( null, $kind( [ 'minSendable' => 1000.0, 'maxSendable' => 1000.0 ] + $valid ), 'whole-number floats are accepted, max may equal min' );
        $this->assertSame( 'bad_limits', $kind( [ 'minSendable' => 0.0 ] + $valid ) );
        $this->assertSame( 'bad_limits', $kind( [ 'minSendable' => 1000.5 ] + $valid ) );
        $this->assertSame( 'bad_limits', $kind( [ 'minSendable' => -5 ] + $valid ) );
        $this->assertSame( 'no_callback', $kind( [ 'callback' => 'http://example.com/cb' ] + $valid ), 'the callback must be https' );
        $this->assertSame( 'not_json', $kind( '<html>welcome</html>' ) );
        $this->assertSame( 'lnurl_error', $kind( [ 'status' => 'ERROR', 'reason' => 'no such user' ] ) );
        $this->assertSame( 'not_pay_request', $kind( [ 'tag' => 'withdrawRequest' ] + $valid ) );
        $this->assertSame( 'no_callback', $kind( [ 'callback' => '' ] + $valid ) );
        $this->assertSame( 'no_callback', $kind( [ 'callback' => 'javascript:alert(1)' ] + $valid ) );
        $this->assertSame( 'bad_limits', $kind( [ 'minSendable' => 5000, 'maxSendable' => 1000 ] + $valid ) );
        $this->assertSame( 'bad_limits', $kind( [ 'minSendable' => 'x' ] + $valid ) );
        unset( $valid['callback'] );
        $this->assertSame( 'no_callback', $kind( $valid ) );
        $http->urls = [];
        $http->status = 200;
        $http->body = json_encode( $valid + [ 'callback' => 'https://example.com/cb' ] );
        Lightning::check( $http, 'Me@Example.COM' );
        $this->assertSame( [ 'https://example.com/.well-known/lnurlp/me' ], $http->urls, 'name and domain are lower-cased in the LUD-16 URL' );
        $http->fail = new RuntimeException( 'http transport failure' );
        $this->assertSame( [ 'ok' => false, 'kind' => 'unreachable' ], Lightning::check( $http, 'me@example.com' ) );
    }
}
