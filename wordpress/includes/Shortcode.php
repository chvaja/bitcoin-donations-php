<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** The [bitcoin_donate] shortcode. It takes no attributes: a site has one wallet. */
final class Shortcode
{
    public const TAG = 'bitcoin_donate';

    public function __construct( private readonly Plugin $plugin )
    {
    }

    public function register(): void
    {
        // Late, and only when free, so another plugin that already owns the tag is not overwritten.
        add_action( 'init', function (): void {
            if ( ! shortcode_exists( self::TAG ) ) {
                add_shortcode( self::TAG, [ $this, 'render' ] );
            }
        }, 20 );
    }

    public function render(): string
    {
        return $this->plugin->renderWidget();
    }

    /** True when the tag belongs to some other plugin (checked on the settings page). */
    public function isTakenByOther(): bool
    {
        global $shortcode_tags;
        return shortcode_exists( self::TAG ) && ( ! isset( $shortcode_tags[ self::TAG ] ) || $shortcode_tags[ self::TAG ] !== [ $this, 'render' ] );
    }
}
