<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

use BitcoinDonations\SystemClock;
use BitcoinDonations\Widget\WidgetRenderer;

defined( 'ABSPATH' ) || exit;

/** Thin WordPress wrapper: wires the hooks, hands WordPress services to Runtime and prints what Runtime decides. */
final class Plugin
{
    public const SCRIPT_PREFIX = 'bitcoin-donations-';
    public const SETTINGS_PAGE = 'bitcoin-donations';
    public const CRON_HOOK = 'bitcoin_donations_check';
    public const CRON_SCHEDULE = 'bitcoin_donations_minute';

    private ?Runtime $runtime = null;
    private readonly Shortcode $shortcode;

    public function __construct( private readonly string $mainFile )
    {
        $this->shortcode = new Shortcode( $this );
    }

    public function register(): void
    {
        // The translations of the settings page ship in languages/; WordPress would not look there by itself.
        add_action( 'init', [ $this, 'loadTranslations' ], 0 );
        add_action( 'init', [ $this, 'registerAssets' ], 5 );
        $this->shortcode->register();
        ( new Block( $this ) )->register();
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueueStyleForShortcodePosts' ] );
        // Translations may only be loaded from init on, and the runtime needs them, so the parts that use it start there.
        add_action( 'init', [ $this, 'registerRuntimeParts' ], 1 );
        // The payment check runs in WP-cron, never while a page is rendered.
        add_filter( 'cron_schedules', [ $this, 'addCronSchedule' ] );
        add_action( self::CRON_HOOK, [ $this, 'runScheduledCheck' ] );
        add_action( 'init', [ $this, 'ensureCronEvent' ] );
    }

    public function loadTranslations(): void
    {
        // WordPress itself only looks in its languages folder; the bundled files cover every language of the plugin.
        load_textdomain( 'self-custody-donations-for-bitcoin', $this->path( 'languages/self-custody-donations-for-bitcoin-' . determine_locale() . '.mo' ) );
    }

    /** @param array<string, array{interval: int, display: string}> $schedules */
    public function addCronSchedule( array $schedules ): array
    {
        $schedules[ self::CRON_SCHEDULE ] = [ 'interval' => 60, 'display' => __( 'Every minute', 'self-custody-donations-for-bitcoin' ) ];
        return $schedules;
    }

    public function ensureCronEvent(): void
    {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + 30, self::CRON_SCHEDULE, self::CRON_HOOK );
        }
    }

    public function runScheduledCheck(): void
    {
        $this->runtime()->refresh();
    }

    public function registerRuntimeParts(): void
    {
        if ( is_admin() ) {
            add_action( 'admin_init', [ new Settings( $this->runtime() ), 'register' ] );
            ( new AdminPage( $this, $this->runtime(), $this->shortcode ) )->register();
            ( new Privacy() )->register();
        }
        ( new SiteHealth( $this->runtime() ) )->register();
    }

    /** The decision logic, built on first use with the WordPress services it depends on. */
    public function runtime(): Runtime
    {
        if ( $this->runtime === null ) {
            $this->runtime = new Runtime(
                new WpOptions(),
                new WpHttpClient(),
                new SystemClock(),
                (string) get_bloginfo( 'name' ),
                new WpHttpClient( true ),
                wp_salt( 'auth' )
            );
        }
        return $this->runtime;
    }

    /** URL of a file inside the plugin folder. */
    public function url( string $relative ): string
    {
        return plugins_url( $relative, $this->mainFile );
    }

    /** Filesystem path of a file inside the plugin folder. */
    public function path( string $relative ): string
    {
        return plugin_dir_path( $this->mainFile ) . $relative;
    }

    public function settingsUrl(): string
    {
        return admin_url( 'options-general.php?page=' . self::SETTINGS_PAGE );
    }

    /** Registers the files listed by the core. Printing is left to enqueueing, so only pages with a widget load them. */
    public function registerAssets(): void
    {
        $base = $this->url( 'core/public/' );
        $version = defined( 'BITCOIN_DONATIONS_VERSION' ) ? BITCOIN_DONATIONS_VERSION : null;
        $previous = [];
        foreach ( WidgetRenderer::ASSETS['scripts'] as $key => $file ) {
            wp_register_script( self::SCRIPT_PREFIX . $key, $base . $file, $previous, $version, [ 'in_footer' => true, 'strategy' => 'defer' ] );
            $previous = [ self::SCRIPT_PREFIX . $key ];
        }
        foreach ( WidgetRenderer::ASSETS['styles'] as $key => $file ) {
            wp_register_style( self::SCRIPT_PREFIX . $key, $base . $file, [], $version );
        }
    }

    /** Styles go into the page head when the post uses the shortcode; a shortcode elsewhere enqueues them while rendering. */
    public function enqueueStyleForShortcodePosts(): void
    {
        $post = get_post();
        if ( is_singular() && $post instanceof \WP_Post && has_shortcode( $post->post_content, Shortcode::TAG ) ) {
            $this->enqueueAssets( false );
        }
    }

    /** The one rendering path for the block and the shortcode. Returns the markup; never prints. $button: the placement's own button text. */
    public function renderWidget( string $button = '' ): string
    {
        $decision = $this->runtime()->decideWidget( current_user_can( 'manage_options' ), SettingsSanitizer::cleanButtonText( $button ) );
        if ( $decision['kind'] === 'markup' ) {
            $this->enqueueAssets( true );
            return $decision['html'];
        }
        if ( $decision['kind'] === 'notice' ) {
            return '<p class="bd-notice">' . esc_html( $this->noticeText( $decision['reason'] ) ) . ' '
                . '<a href="' . esc_url( $this->settingsUrl() ) . '">' . esc_html__( 'Open the settings', 'self-custody-donations-for-bitcoin' ) . '</a></p>';
        }
        return '';
    }

    private function enqueueAssets( bool $withScripts ): void
    {
        foreach ( array_keys( WidgetRenderer::ASSETS['styles'] ) as $key ) {
            wp_enqueue_style( self::SCRIPT_PREFIX . $key );
        }
        if ( $withScripts ) {
            foreach ( array_keys( WidgetRenderer::ASSETS['scripts'] ) as $key ) {
                wp_enqueue_script( self::SCRIPT_PREFIX . $key );
            }
        }
    }

    /** Why the widget is missing, for administrators only. */
    private function noticeText( string $reason ): string
    {
        return match ( $reason ) {
            'not_configured' => __( 'Bitcoin donations: the widget is hidden because no wallet or address list has been entered.', 'self-custody-donations-for-bitcoin' ),
            'config_error' => __( 'Bitcoin donations: the widget is hidden because the settings contain a problem.', 'self-custody-donations-for-bitcoin' ),
            'unconfirmed' => __( 'Bitcoin donations: the widget is hidden until you confirm the first addresses.', 'self-custody-donations-for-bitcoin' ),
            'pending' => __( 'Bitcoin donations: the widget is hidden until the payment-check service has answered once.', 'self-custody-donations-for-bitcoin' ),
            default => __( 'Bitcoin donations: the widget is hidden because of a problem with the setup or the payment-check service.', 'self-custody-donations-for-bitcoin' ),
        };
    }
}
