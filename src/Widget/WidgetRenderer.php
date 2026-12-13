<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Widget;

use BitcoinDonations\Config;
use BitcoinDonations\Result;

/** Server-rendered widget markup. The JS reads only the data-bd-* attributes. */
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
        $texts = $config->texts;
        return '<div class="bd-widget" data-bd-address="' . $e( (string) $result->address ) . '" data-bd-qr="' . $e( (string) $result->qr ) . '"'
            . ' data-bd-copy="' . $e( $texts['copy'] ) . '" data-bd-copied="' . $e( $texts['copied'] ) . '">' . "\n"
            . '  <p class="bd-title">' . $e( $texts['title'] ) . '</p>' . "\n"
            . '  <div class="bd-qr"></div>' . "\n"
            . '  <p class="bd-address"><a class="bd-link" href="' . $e( (string) $result->uri ) . '"><code>' . $e( (string) $result->address ) . '</code></a></p>' . "\n"
            . '</div>' . "\n";
    }

    private static function escape( string $s ): string
    {
        return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
    }
}
