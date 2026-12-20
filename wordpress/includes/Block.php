<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** The "Bitcoin Donation" block. Its name is stored in post content for good, so it must never change. */
final class Block
{
    public const EDITOR_HANDLE = 'bitcoin-donations-block-editor';

    public function __construct( private readonly Plugin $plugin )
    {
    }

    public function register(): void
    {
        add_action( 'init', [ $this, 'registerBlock' ], 10 );
    }

    public function registerBlock(): void
    {
        $dir = dirname( __DIR__ ) . '/block';
        wp_register_script(
            self::EDITOR_HANDLE,
            $this->plugin->url( 'block/editor.js' ),
            [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ],
            defined( 'BITCOIN_DONATIONS_VERSION' ) ? BITCOIN_DONATIONS_VERSION : null,
            [ 'in_footer' => true ]
        );
        wp_set_script_translations( self::EDITOR_HANDLE, 'self-custody-donations-for-bitcoin', $this->plugin->path( 'languages' ) );
        wp_add_inline_script( self::EDITOR_HANDLE, 'window.bitcoinDonationsBlock = ' . wp_json_encode( [
            'canManage' => current_user_can( 'manage_options' ),
        ] ) . ';', 'before' );
        register_block_type( $dir, [ 'render_callback' => [ $this, 'render' ] ] );
    }

    /** @param array<string, mixed> $attributes */
    public function render( array $attributes = [] ): string
    {
        return $this->plugin->renderWidget( is_string( $attributes['button'] ?? null ) ? $attributes['button'] : '' );
    }
}
