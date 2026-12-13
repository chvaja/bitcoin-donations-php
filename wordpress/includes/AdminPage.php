<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/**
 * Settings -> Bitcoin Donations. Shows the form, the core's installation report and the confirmation form.
 * Capability and nonce checks come from WordPress (Settings API for the form, check_admin_referer for the confirmation).
 */
final class AdminPage
{
    private const CONFIRM_ACTION = 'bitcoin_donations_confirm';
    private const CONFIRM_RESULTS = [ 'confirmed', 'invalid', 'mismatch', 'config_error' ];

    public function __construct( private readonly Plugin $plugin, private readonly Runtime $runtime, private readonly Shortcode $shortcode )
    {
    }

    public function register(): void
    {
        add_action( 'admin_menu', [ $this, 'addMenu' ] );
        add_action( 'admin_post_' . self::CONFIRM_ACTION, [ $this, 'handleConfirm' ] );
    }

    public function addMenu(): void
    {
        add_options_page(
            __( 'Bitcoin Donations', 'self-hosted-bitcoin-donations' ),
            __( 'Bitcoin Donations', 'self-hosted-bitcoin-donations' ),
            'manage_options',
            Plugin::SETTINGS_PAGE,
            [ $this, 'render' ]
        );
    }

    public function handleConfirm(): void
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'self-hosted-bitcoin-donations' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( self::CONFIRM_ACTION );
        $typed = isset( $_POST['bd_suffix'] ) && is_string( $_POST['bd_suffix'] ) ? sanitize_text_field( wp_unslash( $_POST['bd_suffix'] ) ) : '';
        $result = $this->runtime->confirm( $typed );
        wp_safe_redirect( add_query_arg( 'bd_confirm', $result, $this->plugin->settingsUrl() ) );
        exit;
    }

    public function render(): void
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $settings = $this->runtime->settings();
        echo '<div class="wrap"><h1>' . esc_html__( 'Bitcoin Donations', 'self-hosted-bitcoin-donations' ) . '</h1>';
        $this->renderFlashNotices();
        $this->renderEnvironmentNotices( $settings );
        $this->renderServiceInfo( $settings );
        $this->renderForm( $settings );
        $this->renderStatus();
        echo '</div>';
    }

    private function renderFlashNotices(): void
    {
        settings_errors( Runtime::SETTINGS_OPTION );
        $confirm = isset( $_GET['bd_confirm'] ) && is_string( $_GET['bd_confirm'] ) ? sanitize_key( wp_unslash( $_GET['bd_confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        $messages = [
            'confirmed' => [ 'success', __( 'The addresses are confirmed. The widget is now visible to visitors.', 'self-hosted-bitcoin-donations' ) ],
            'invalid' => [ 'error', __( 'Enter exactly the last 6 characters of the address shown below.', 'self-hosted-bitcoin-donations' ) ],
            'mismatch' => [ 'error', __( 'These characters do not match the address derived from your settings. Compare it with your wallet and check what you entered.', 'self-hosted-bitcoin-donations' ) ],
            'config_error' => [ 'error', __( 'The settings cannot be used yet, so there is nothing to confirm.', 'self-hosted-bitcoin-donations' ) ],
        ];
        if ( in_array( $confirm, self::CONFIRM_RESULTS, true ) ) {
            printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $messages[ $confirm ][0] ), esc_html( $messages[ $confirm ][1] ) );
        }
        $changed = isset( $_GET['settings-updated'] ) || $confirm === 'confirmed'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        if ( $changed ) {
            echo '<div class="notice notice-info"><p>' . esc_html__( 'If you use a plugin that caches pages, clear its cache now. Otherwise visitors may keep seeing the addresses of the previous wallet, or an empty space.', 'self-hosted-bitcoin-donations' ) . '</p></div>';
        }
    }

    /** @param array<string, string> $settings */
    private function renderEnvironmentNotices( array $settings ): void
    {
        if ( ! extension_loaded( 'gmp' ) ) {
            $text = $settings['mode'] === 'wallet'
                ? __( 'The PHP extension GMP is missing on this server, so a wallet cannot be used. Choose "Address list" instead: export a list of addresses from your wallet and paste it. That mode works without GMP.', 'self-hosted-bitcoin-donations' )
                : __( 'The PHP extension GMP is missing on this server. It is only needed for the wallet mode; the address list works without it.', 'self-hosted-bitcoin-donations' );
            printf( '<div class="notice notice-%s"><p>%s</p></div>', $settings['mode'] === 'wallet' ? 'error' : 'info', esc_html( $text ) );
        }
        if ( $this->shortcode->isTakenByOther() ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another plugin already uses the shortcode [bitcoin_donate], so it will not show this widget. Use the "Bitcoin Donation" block instead.', 'self-hosted-bitcoin-donations' ) . '</p></div>';
        }
    }

    /** What the server will contact, shown before anything is saved (nothing is contacted until then). */
    private function renderServiceInfo( array $settings ): void
    {
        echo '<p>' . esc_html__( 'Your server asks a payment-check service whether the donation address on display has received a payment. Only that address is sent, never your wallet key or descriptor. The service sees your server\'s IP address, not your site address. Nothing is contacted until you save these settings, and visitors\' browsers never contact it.', 'self-hosted-bitcoin-donations' ) . '</p>';
        $url = $settings['esplora'] === 'custom' && $settings['esplora_url'] !== '' ? $settings['esplora_url'] : 'https://mempool.space/';
        echo '<p>' . sprintf(
            /* translators: %s: address of the payment-check service */
            esc_html__( 'Service currently selected: %s', 'self-hosted-bitcoin-donations' ),
            '<code>' . esc_html( $url ) . '</code>'
        ) . '</p>';
        $default = 'https://mempool.space/';
        if ( $url === $default ) {
            echo '<p>' . sprintf(
                /* translators: 1: link to the terms of service, 2: link to the privacy policy */
                esc_html__( 'mempool.space: %1$s, %2$s.', 'self-hosted-bitcoin-donations' ),
                '<a href="https://mempool.space/terms-of-service" target="_blank" rel="noopener">' . esc_html__( 'terms of service', 'self-hosted-bitcoin-donations' ) . '</a>',
                '<a href="https://mempool.space/privacy-policy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'self-hosted-bitcoin-donations' ) . '</a>'
            ) . '</p>';
        }
    }

    /** @param array<string, string> $s */
    private function renderForm( array $s ): void
    {
        $name = Runtime::SETTINGS_OPTION;
        $canService = Settings::canChangeService();
        echo '<form method="post" action="options.php">';
        settings_fields( Settings::GROUP );
        echo '<table class="form-table" role="presentation">';

        echo '<tr><th scope="row">' . esc_html__( 'Input', 'self-hosted-bitcoin-donations' ) . '</th><td>';
        foreach ( [ 'wallet' => __( 'Wallet (descriptor, wallet backup file or xpub)', 'self-hosted-bitcoin-donations' ), 'list' => __( 'Address list', 'self-hosted-bitcoin-donations' ) ] as $value => $label ) {
            printf( '<label><input type="radio" name="%s[mode]" value="%s" %s> %s</label><br>', esc_attr( $name ), esc_attr( $value ), checked( $s['mode'], $value, false ), esc_html( $label ) );
        }
        echo '<p class="description">' . esc_html__( 'The text of the mode you do not choose stays saved but is not used.', 'self-hosted-bitcoin-donations' ) . '</p></td></tr>';

        $this->textareaRow( 'wallet', __( 'Wallet', 'self-hosted-bitcoin-donations' ), $s['wallet'], __( 'Paste an output descriptor, the contents of a multisig wallet backup (BSMS, Coldcard, Sparrow) or a bare xpub/ypub/zpub. Public keys only: private keys are refused.', 'self-hosted-bitcoin-donations' ) );

        echo '<tr><th scope="row"><label for="bd-script-type">' . esc_html__( 'Address type for a bare xpub', 'self-hosted-bitcoin-donations' ) . '</label></th><td><select id="bd-script-type" name="' . esc_attr( $name ) . '[script_type]">';
        $types = [
            '' => __( '(not needed)', 'self-hosted-bitcoin-donations' ),
            'wpkh' => __( 'Native SegWit (bc1q...)', 'self-hosted-bitcoin-donations' ),
            'sh-wpkh' => __( 'Wrapped SegWit (3...)', 'self-hosted-bitcoin-donations' ),
            'pkh' => __( 'Legacy (1...)', 'self-hosted-bitcoin-donations' ),
            'tr' => __( 'Taproot (bc1p...)', 'self-hosted-bitcoin-donations' ),
        ];
        foreach ( $types as $value => $label ) {
            printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $s['script_type'], $value, false ), esc_html( $label ) );
        }
        echo '</select></td></tr>';

        $this->textareaRow( 'addresses', __( 'Address list', 'self-hosted-bitcoin-donations' ), $s['addresses'], __( 'One address per line.', 'self-hosted-bitcoin-donations' ) );

        echo '<tr><th scope="row"><label for="bd-network">' . esc_html__( 'Network', 'self-hosted-bitcoin-donations' ) . '</label></th><td><select id="bd-network" name="' . esc_attr( $name ) . '[network]">';
        foreach ( [ 'mainnet' => __( 'Bitcoin (mainnet)', 'self-hosted-bitcoin-donations' ), 'testnet4' => 'testnet4', 'signet' => 'signet' ] as $value => $label ) {
            printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $s['network'], $value, false ), esc_html( $label ) );
        }
        echo '</select></td></tr>';

        echo '<tr><th scope="row">' . esc_html__( 'Payment-check service', 'self-hosted-bitcoin-donations' ) . '</th><td>';
        printf( '<label><input type="radio" name="%s[esplora]" value="default" %s> %s</label><br>', esc_attr( $name ), checked( $s['esplora'], 'default', false ), esc_html__( 'mempool.space (default)', 'self-hosted-bitcoin-donations' ) );
        printf( '<label><input type="radio" name="%s[esplora]" value="custom" %s %s> %s</label><br>', esc_attr( $name ), checked( $s['esplora'], 'custom', false ), $canService ? '' : 'disabled', esc_html__( 'Your own Esplora instance:', 'self-hosted-bitcoin-donations' ) );
        if ( $canService ) {
            printf( '<input type="url" class="regular-text" name="%s[esplora_url]" value="%s" placeholder="https://">', esc_attr( $name ), esc_attr( $s['esplora_url'] ) );
        } else {
            echo '<p class="description">' . esc_html__( 'On a network of sites only the network administrator can enter the address of an own instance.', 'self-hosted-bitcoin-donations' ) . '</p>';
        }
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="bd-label">' . esc_html__( 'Label', 'self-hosted-bitcoin-donations' ) . '</label></th><td>';
        printf( '<input type="text" id="bd-label" class="regular-text" name="%s[label]" value="%s" placeholder="%s">', esc_attr( $name ), esc_attr( $s['label'] ), esc_attr( (string) get_bloginfo( 'name' ) ) );
        echo '<p class="description">' . esc_html__( 'The donor sees this in their wallet. Defaults to the site name.', 'self-hosted-bitcoin-donations' ) . '</p></td></tr>';

        echo '</table>';
        submit_button();
        echo '</form>';
    }

    private function textareaRow( string $key, string $title, string $value, string $help ): void
    {
        printf(
            '<tr><th scope="row"><label for="bd-%1$s">%2$s</label></th><td><textarea id="bd-%1$s" name="%3$s[%1$s]" rows="6" class="large-text code" spellcheck="false" autocomplete="off">%4$s</textarea><p class="description">%5$s</p></td></tr>',
            esc_attr( $key ),
            esc_html( $title ),
            esc_attr( Runtime::SETTINGS_OPTION ),
            esc_textarea( $value ),
            esc_html( $help )
        );
    }

    private function renderStatus(): void
    {
        $inspection = $this->runtime->inspect();
        echo '<h2>' . esc_html__( 'Status', 'self-hosted-bitcoin-donations' ) . '</h2>';
        if ( $inspection['state'] === 'unconfigured' ) {
            echo '<p>' . esc_html__( 'Nothing is configured yet. Visitors see nothing.', 'self-hosted-bitcoin-donations' ) . '</p>';
            return;
        }
        if ( $inspection['state'] === 'error' ) {
            // Core messages are technical and in English; they never contain key material.
            echo '<p><strong>' . esc_html__( 'The settings cannot be used:', 'self-hosted-bitcoin-donations' ) . '</strong> ' . esc_html( $inspection['message'] ) . '</p><p>' . esc_html__( 'Visitors see nothing.', 'self-hosted-bitcoin-donations' ) . '</p>';
            return;
        }
        $report = $inspection['report'];
        foreach ( $report['warnings'] as $warning ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning ) . '</p></div>';
        }
        if ( ! $report['confirmed'] ) {
            $this->renderConfirmation( $report );
            return;
        }
        $this->renderHealth( $report['health'] );
    }

    /** @param array<string, mixed> $report */
    private function renderConfirmation( array $report ): void
    {
        echo '<p><strong>' . esc_html__( 'Visitors see nothing until you confirm the first addresses.', 'self-hosted-bitcoin-donations' ) . '</strong></p>';
        /* translators: 1: description of address type and derivation path, 2: network name */
        echo '<p>' . sprintf( esc_html__( 'Used: %1$s on %2$s.', 'self-hosted-bitcoin-donations' ), esc_html( (string) $report['description'] ), esc_html( (string) $report['network'] ) ) . '</p>';
        echo '<p>' . esc_html__( 'Compare these with the first receive addresses in your wallet:', 'self-hosted-bitcoin-donations' ) . '</p><ol>';
        foreach ( $report['addresses'] as $address ) {
            echo '<li><code>' . esc_html( (string) $address ) . '</code></li>';
        }
        echo '</ol>';
        $test = $report['esplora_test'];
        echo '<p>' . ( $test['ok']
            ? esc_html__( 'Test connection to the payment-check service: works.', 'self-hosted-bitcoin-donations' )
            /* translators: %s: short error code */
            : sprintf( esc_html__( 'Test connection to the payment-check service: failed (%s).', 'self-hosted-bitcoin-donations' ), esc_html( (string) $test['kind'] ) ) ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr( self::CONFIRM_ACTION ) . '">';
        wp_nonce_field( self::CONFIRM_ACTION );
        $position = count( $report['addresses'] );
        echo '<p><label for="bd-suffix">' . sprintf(
            /* translators: %d: position of the address in the list above */
            esc_html__( 'If they match, type the last 6 characters of address number %d, as your wallet shows it:', 'self-hosted-bitcoin-donations' ),
            (int) $position
        ) . '</label> <input type="text" id="bd-suffix" name="bd_suffix" maxlength="6" size="8" autocomplete="off" spellcheck="false"></p>';
        submit_button( __( 'Confirm addresses', 'self-hosted-bitcoin-donations' ), 'primary', 'submit', false );
        echo '</form>';
    }

    /** @param array{working: ?bool, since: ?int, kind: ?string, exhausted: bool} $health */
    private function renderHealth( array $health ): void
    {
        if ( $health['working'] ) {
            echo '<p>' . esc_html__( 'Payment check: working.', 'self-hosted-bitcoin-donations' ) . '</p>';
        } elseif ( $health['kind'] !== null ) {
            echo '<p>' . sprintf(
                /* translators: 1: date and time, 2: short error code */
                esc_html__( 'Payment check: not working since %1$s (%2$s). The last verified address stays on display.', 'self-hosted-bitcoin-donations' ),
                esc_html( $health['since'] === null ? '?' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $health['since'] ) ),
                esc_html( $health['kind'] )
            ) . '</p>';
        } else {
            echo '<p>' . esc_html__( 'Payment check: waiting for the first visit to a page with the widget.', 'self-hosted-bitcoin-donations' ) . '</p>';
        }
        if ( $health['exhausted'] ) {
            echo '<p>' . esc_html__( 'The address list is used up. Add more addresses.', 'self-hosted-bitcoin-donations' ) . '</p>';
        }
    }
}
