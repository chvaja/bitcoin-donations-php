<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Widget;

use BitcoinDonations\Config;
use BitcoinDonations\Result;

/**
 * Server-rendered widget element. The script reads only its data-bd-* attributes and replaces the content with the
 * card; the address link inside is what visitors without JavaScript see.
 */
final class WidgetRenderer
{
    /**
     * The one list of files the widget needs, relative to the public/ folder, in load order.
     * Both render() and host integrations that enqueue assets themselves read it; keys are stable handle suffixes.
     */
    public const ASSETS = [
        'scripts' => [ 'qrcode' => 'vendor/qrcode.js', 'widget' => 'bitcoin-donations.js' ],
        'styles' => [ 'widget' => 'bitcoin-donations.css' ],
    ];

    /** Markup plus the style and script tags for the configured assets_url. */
    public static function render( Result $result, Config $config ): string
    {
        if ( ! $result->isOk() ) {
            return '';
        }
        $assets = self::escape( $config->assetsUrl );
        $links = '';
        foreach ( self::ASSETS['styles'] as $file ) {
            $links .= '<link rel="stylesheet" href="' . $assets . '/' . $file . '">' . "\n";
        }
        $scripts = '';
        foreach ( self::ASSETS['scripts'] as $file ) {
            $scripts .= '<script src="' . $assets . '/' . $file . '" defer></script>' . "\n";
        }
        return $links . self::markup( $result, $config ) . $scripts;
    }

    /** The widget element alone, without style or script tags (for hosts that load assets themselves). */
    public static function markup( Result $result, Config $config ): string
    {
        if ( ! $result->isOk() ) {
            return '';
        }
        $e = self::escape( ... );
        $attributes = '';
        $values = [ 'address' => $result->address, 'uri' => $result->uri, 'qr' => $result->qr, 'lightning' => $result->lightning, 'lnurl' => $result->lnurl, 'offer' => $result->offer, 'description' => $result->description ];
        foreach ( $values as $name => $value ) {
            if ( $value !== null ) {
                $attributes .= ' data-bd-' . $name . '="' . $e( $value ) . '"';
            }
        }
        if ( $result->fixed ) {
            $attributes .= ' data-bd-fixed="1"';
        }
        foreach ( $config->texts as $key => $text ) {
            $name = in_array( $key, [ 'bitcoin', 'lightning' ], true ) ? 'label-' . $key : $key;
            $attributes .= ' data-bd-' . $name . '="' . $e( $text ) . '"';
        }
        // What visitors without JavaScript see: the on-chain request, or the Lightning link when there is no address.
        $link = $result->uri ?? 'lightning:' . ( $result->lnurl !== null ? strtoupper( $result->lnurl ) : (string) $result->offer );
        $shown = $result->address ?? $result->lightning ?? (string) $result->offer;
        return '<div class="bd-widget"' . $attributes . '>' . "\n"
            . '  <p class="bd-address"><a href="' . $e( $link ) . '"><code>' . $e( $shown ) . '</code></a></p>' . "\n"
            . '</div>' . "\n";
    }

    private static function escape( string $s ): string
    {
        return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
    }
}
