<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

use BitcoinDonations\Encoding\Bech32;
use BitcoinDonations\Http\HttpClient;

/**
 * Format checks for the optional Lightning entries of the configuration. Showing an entry never talks to the network:
 * a Lightning address is shown to people as text, and a BOLT12 offer is never resolved or fetched (a DNS answer
 * cannot be trusted without DNSSEC validation). The one exception is check(), which the owner starts on purpose.
 * Messages name the kind and position of a problem, never the value.
 */
final class Lightning
{
    private const BECH32_CHARSET = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
    private const OFFER_MIN_LENGTH = 24;
    /**
     * Longest accepted offer. Real offers with blinded paths run from about 300 to over 1000 characters (Alby Hub
     * ~660). The QR code of an offer is the offer alone in upper case; its largest form (QR version 40, error
     * correction M) holds 3391 alphanumeric characters, so 3000 leaves a margin and every accepted offer fits one
     * QR code. A longer offer is refused here instead of silently showing no code.
     */
    public const OFFER_MAX_LENGTH = 3000;

    /** @throws ConfigException */
    public static function normalizeAddress( string $text ): string
    {
        $address = strtolower( trim( $text ) );
        $parts = explode( '@', $address );
        if ( count( $parts ) !== 2 || $parts[0] === '' || $parts[1] === '' ) {
            throw new ConfigException( 'lightning_address must look like name@example.com (exactly one @)' );
        }
        [ $local, $domain ] = $parts;
        if ( preg_match( '/^[a-z0-9._+-]{1,64}$/D', $local ) !== 1 ) {
            throw new ConfigException( 'lightning_address: the part before @ may only contain letters, numbers and . _ + - (up to 64 characters)' );
        }
        $labels = explode( '.', $domain );
        $valid = count( $labels ) >= 2 && strlen( $domain ) <= 190 && preg_match( '/^[a-z]{2,63}$|^xn--[a-z0-9-]{1,59}$/D', end( $labels ) ) === 1;
        foreach ( $labels as $label ) {
            $valid = $valid && preg_match( '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/D', $label ) === 1;
        }
        if ( ! $valid ) {
            throw new ConfigException( 'lightning_address: the part after @ must be a domain name such as example.com' );
        }
        return $address;
    }

    /**
     * @return string the offer in lower case
     * @throws ConfigException
     */
    public static function normalizeOffer( string $text ): string
    {
        $offer = trim( $text );
        if ( $offer !== strtolower( $offer ) && $offer !== strtoupper( $offer ) ) {
            throw new ConfigException( 'bolt12_offer must not mix upper and lower case' );
        }
        $offer = strtolower( $offer );
        if ( strncmp( $offer, 'lno1', 4 ) !== 0 ) {
            throw new ConfigException( 'bolt12_offer must be a BOLT12 offer that starts with lno1 (an invoice or a BOLT11 request is not accepted)' );
        }
        $length = strlen( $offer );
        if ( $length < self::OFFER_MIN_LENGTH || $length > self::OFFER_MAX_LENGTH ) {
            throw new ConfigException( 'bolt12_offer must be between ' . self::OFFER_MIN_LENGTH . ' and ' . self::OFFER_MAX_LENGTH . ' characters long' );
        }
        $valid = strspn( substr( $offer, 4 ), self::BECH32_CHARSET );
        if ( $valid !== $length - 4 ) {
            throw new ConfigException( 'bolt12_offer: character ' . ( $valid + 5 ) . ' is not valid in a bech32 string (remove spaces, line breaks and a "+" continuation)' );
        }
        $padding = ( 5 * ( $length - 4 ) ) % 8;
        $last = strpos( self::BECH32_CHARSET, $offer[ $length - 1 ] );
        if ( $padding >= 5 || ( $last & ( ( 1 << $padding ) - 1 ) ) !== 0 ) {
            throw new ConfigException( 'bolt12_offer is cut off or damaged: its data does not end on a byte boundary' );
        }
        return $offer;
    }

    /**
     * The LNURL-pay endpoint of a Lightning address (LUD-16): https://domain/.well-known/lnurlp/name.
     * @param string $address a normalized address (see normalizeAddress())
     */
    public static function lnurlpUrl( string $address ): string
    {
        [ $name, $domain ] = explode( '@', strtolower( $address ), 2 );
        return 'https://' . $domain . '/.well-known/lnurlp/' . $name;
    }

    /**
     * The URL as a bech32 LNURL (LUD-01) in lower case; wallets accept either case, the QR code uses upper case.
     * Long strings are fine here: the 90 character limit of bech32 addresses does not apply to LNURL.
     */
    public static function lnurlEncode( string $url ): string
    {
        $data = Bech32::convertBits( array_values( unpack( 'C*', $url ) ), 8, 5, true );
        return Bech32::encodeRaw( 'lnurl', $data, Bech32::BECH32 );
    }

    /** The bech32 LNURL of a normalized Lightning address. */
    public static function lnurl( string $address ): string
    {
        return self::lnurlEncode( self::lnurlpUrl( $address ) );
    }

    /**
     * One LNURL-pay lookup (LUD-16) for a Lightning address, on the owner's explicit request only: does the domain
     * answer with a valid payRequest (LUD-06: tag payRequest, a callback URL, minSendable and maxSendable)?
     * Redirects are never followed (the HTTP clients refuse them), and the answer is read, never stored or logged:
     * the result names only the kind of failure.
     *
     * @param string $address a normalized address (see normalizeAddress())
     * @return array{ok: bool, kind: ?string, status?: int} status: the HTTP status, only with kind http_error kind: unreachable | http_status (404) | http_redirect (3xx) | http_error (any other status) | not_json | lnurl_error | not_pay_request | no_callback | bad_limits
     */
    public static function check( HttpClient $http, string $address, float $timeout = 5.0 ): array
    {
        try {
            $response = $http->get( self::lnurlpUrl( $address ), $timeout );
        } catch ( \RuntimeException $e ) {
            return [ 'ok' => false, 'kind' => 'unreachable' ];
        }
        if ( $response->status !== 200 ) {
            $kind = match ( true ) {
                $response->status === 404 => 'http_status',
                $response->status >= 300 && $response->status < 400 => 'http_redirect',
                default => 'http_error',
            };
            return $kind === 'http_error' ? [ 'ok' => false, 'kind' => $kind, 'status' => $response->status ] : [ 'ok' => false, 'kind' => $kind ];
        }
        $data = json_decode( $response->body, true );
        if ( ! is_array( $data ) ) {
            return [ 'ok' => false, 'kind' => 'not_json' ];
        }
        if ( ( $data['status'] ?? null ) === 'ERROR' ) {
            return [ 'ok' => false, 'kind' => 'lnurl_error' ];
        }
        if ( ( $data['tag'] ?? null ) !== 'payRequest' ) {
            return [ 'ok' => false, 'kind' => 'not_pay_request' ];
        }
        $callback = $data['callback'] ?? null;
        if ( ! is_string( $callback ) || preg_match( '#^https://[^\s/]+#i', $callback ) !== 1 ) {
            return [ 'ok' => false, 'kind' => 'no_callback' ];
        }
        $min = $data['minSendable'] ?? null;
        $max = $data['maxSendable'] ?? null;
        $whole = static fn ( mixed $n ): bool => is_int( $n ) || ( is_float( $n ) && is_finite( $n ) && floor( $n ) === $n );
        if ( ! $whole( $min ) || ! $whole( $max ) || $min < 1 || $max < $min ) {
            return [ 'ok' => false, 'kind' => 'bad_limits' ];
        }
        return [ 'ok' => true, 'kind' => null ];
    }
}
