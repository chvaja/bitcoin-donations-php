<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

use BitcoinDonations\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Settings -> Bitcoin Donations. Shows the form, the core's installation report and the confirmation form.
 * Capability and nonce checks come from WordPress (Settings API for the form, check_admin_referer for the confirmation).
 */
final class AdminPage
{
    private const CONFIRM_ACTION = 'bitcoin_donations_confirm';
    private const TEST_ACTION = 'bitcoin_donations_test';
    private const DEMO_ACTION = 'bitcoin_donations_demo';
    /** Public signet test addresses, copied from the repository's demo list by the build. */
    private const DEMO_FILE = 'data/signet-demo-addresses.txt';
    /** Part names of the core's confirmation => form field names (only the on-chain addresses are confirmed). */
    private const CONFIRM_FIELDS = [ 'onchain' => 'bd_suffix' ];
    private const CONFIRM_RESULTS = [ 'confirmed', 'invalid', 'mismatch', 'changed', 'config_error' ];

    public function __construct( private readonly Plugin $plugin, private readonly Runtime $runtime, private readonly Shortcode $shortcode )
    {
    }

    public function register(): void
    {
        add_action( 'admin_menu', [ $this, 'addMenu' ] );
        add_action( 'admin_post_' . self::CONFIRM_ACTION, [ $this, 'handleConfirm' ] );
        add_action( 'admin_post_' . self::TEST_ACTION, [ $this, 'handleTest' ] );
        add_action( 'admin_post_' . self::DEMO_ACTION, [ $this, 'handleDemo' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueueScript' ] );
    }

    public function addMenu(): void
    {
        add_options_page(
            __( 'Bitcoin Donations', 'self-custody-donations-for-bitcoin' ),
            __( 'Bitcoin Donations', 'self-custody-donations-for-bitcoin' ),
            'manage_options',
            Plugin::SETTINGS_PAGE,
            [ $this, 'render' ]
        );
    }

    public function handleConfirm(): void
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'self-custody-donations-for-bitcoin' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( self::CONFIRM_ACTION );
        $typed = [];
        foreach ( self::CONFIRM_FIELDS as $part => $field ) {
            $typed[ $part ] = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
        }
        $digest = isset( $_POST['bd_digest'] ) && is_string( $_POST['bd_digest'] ) ? sanitize_text_field( wp_unslash( $_POST['bd_digest'] ) ) : '';
        $result = $this->runtime->confirm( $typed, $digest );
        if ( $result === 'confirmed' ) {
            // The first payment check runs in the background right away, so the widget appears without waiting for the schedule.
            wp_schedule_single_event( time(), Plugin::CRON_HOOK );
        }
        wp_safe_redirect( add_query_arg( 'bd_confirm', $result, $this->plugin->settingsUrl() ) );
        exit;
    }

    public function handleTest(): void
    {
        $this->guardAdminPost( self::TEST_ACTION, 'bd_test_nonce' );
        wp_safe_redirect( add_query_arg( 'bd_test', $this->runtime->testConnection(), $this->plugin->settingsUrl() ) );
        exit;
    }

    public function handleDemo(): void
    {
        $this->guardAdminPost( self::DEMO_ACTION, 'bd_demo_nonce' );
        $file = $this->plugin->path( self::DEMO_FILE );
        $list = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of this plugin
        $outcome = 'missing';
        if ( trim( $list ) !== '' ) {
            $outcome = $this->runtime->applyTestAddresses( $list ) ? 'done' : 'refused';
        }
        wp_safe_redirect( add_query_arg( 'bd_demo', $outcome, $this->plugin->settingsUrl() ) );
        exit;
    }

    private function guardAdminPost( string $action, string $nonceField ): void
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'self-custody-donations-for-bitcoin' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( $action, $nonceField );
    }

    public function render(): void
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $settings = $this->runtime->settings();
        $inspection = $this->runtime->inspect();
        $status = $this->runtime->status( $inspection );
        echo '<div class="wrap"><h1>' . esc_html__( 'Bitcoin Donations', 'self-custody-donations-for-bitcoin' ) . '</h1>';
        $this->renderFlashNotices();
        $this->renderEnvironmentNotices();
        if ( ! $this->runtime->hasOnchainInput( $settings ) || in_array( 'onchain', $status['pending'], true ) ) {
            $this->renderGetStarted();
        }
        $this->renderStatus( $settings, $inspection, $status );
        $this->renderForm( $settings );
        echo '</div>';
    }

    public function enqueueScript( string $hook ): void
    {
        if ( $hook !== 'settings_page_' . Plugin::SETTINGS_PAGE ) {
            return;
        }
        $version = defined( 'BITCOIN_DONATIONS_VERSION' ) ? BITCOIN_DONATIONS_VERSION : null;
        wp_enqueue_script( Plugin::SCRIPT_PREFIX . 'admin', $this->plugin->url( 'admin/settings.js' ), [], $version, [ 'in_footer' => true ] );
    }

    private function renderFlashNotices(): void
    {
        settings_errors( Runtime::SETTINGS_OPTION );
        $confirm = isset( $_GET['bd_confirm'] ) && is_string( $_GET['bd_confirm'] ) ? sanitize_key( wp_unslash( $_GET['bd_confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        $messages = [
            'confirmed' => [ 'success', __( 'Confirmed. The widget appears after the first payment check, within about a minute.', 'self-custody-donations-for-bitcoin' ) ],
            'invalid' => [ 'error', __( 'Type the last characters of the address in the field below to confirm the addresses.', 'self-custody-donations-for-bitcoin' ) ],
            'mismatch' => [ 'error', __( 'What you typed does not match the addresses derived from your settings. Compare them with your wallet and check what you entered. Nothing was confirmed.', 'self-custody-donations-for-bitcoin' ) ],
            'changed' => [ 'error', __( 'The list of addresses changed since this form was shown. Please compare it again and confirm again.', 'self-custody-donations-for-bitcoin' ) ],
            'config_error' => [ 'error', __( 'The settings cannot be used yet, so there is nothing to confirm.', 'self-custody-donations-for-bitcoin' ) ],
        ];
        if ( in_array( $confirm, self::CONFIRM_RESULTS, true ) ) {
            printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $messages[ $confirm ][0] ), esc_html( $messages[ $confirm ][1] ) );
        }
        $this->renderTestNotice();
        $this->renderLightningNotice();
        if ( isset( $_GET['bd_demo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            $demo = sanitize_key( wp_unslash( (string) $_GET['bd_demo'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            if ( $demo === 'done' ) {
                echo '<div class="notice notice-success"><p>' . esc_html__( 'The signet test addresses were filled in and saved. They are test addresses, not real money. Confirm them in the Status box to continue.', 'self-custody-donations-for-bitcoin' ) . '</p></div>';
            } elseif ( $demo === 'refused' ) {
                echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nothing was changed: an on-chain source is already entered and confirmed. Empty it first if you want to try the signet test addresses.', 'self-custody-donations-for-bitcoin' ) . '</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'The test addresses are not available in this copy of the plugin.', 'self-custody-donations-for-bitcoin' ) . '</p></div>';
            }
        }
        $changed = isset( $_GET['settings-updated'] ) || $confirm === 'confirmed'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        if ( $changed ) {
            echo '<div class="notice notice-info"><p>' . esc_html__( 'If you use a plugin that caches pages, clear its cache now. Otherwise visitors may keep seeing the addresses of the previous wallet, or an empty space.', 'self-custody-donations-for-bitcoin' ) . '</p></div>';
        }
    }

    /** The result of the "Test connection" button (shown once, after the redirect). */
    private function renderTestNotice(): void
    {
        if ( ! isset( $_GET['bd_test'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            return;
        }
        $code = sanitize_key( wp_unslash( (string) $_GET['bd_test'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        if ( $code === 'ok' ) {
            $notice = [ 'success', __( 'Test connection: the payment-check service answered.', 'self-custody-donations-for-bitcoin' ) ];
        } elseif ( $code === 'not_needed' ) {
            $notice = [ 'info', __( 'Test connection: nothing to test, this setup never asks a payment-check service.', 'self-custody-donations-for-bitcoin' ) ];
        } elseif ( $code === 'no_input' ) {
            $notice = [ 'warning', __( 'Test connection: enter and save an on-chain source first.', 'self-custody-donations-for-bitcoin' ) ];
        } elseif ( $code === 'config_error' ) {
            $notice = [ 'error', __( 'Test connection: the saved settings cannot be used yet, see the Status box.', 'self-custody-donations-for-bitcoin' ) ];
        } else {
            /* translators: %s: short error code */
            $notice = [ 'error', sprintf( __( 'Test connection failed: the payment-check service is unreachable (%s).', 'self-custody-donations-for-bitcoin' ), $code ) ];
        }
        printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
    }

    /** The result of the "Check Lightning address" button (shown once, after the redirect). */
    private function renderLightningNotice(): void
    {
        $get = static fn ( string $key ): string => isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        if ( $get( 'bd_ln_key' ) !== $this->runtime->lightningCheckKey() ) {
            return; // the Lightning entries changed since the check: the old result must not outlive them
        }
        $general = $get( 'bd_ln' );
        if ( $general === 'no_input' ) {
            $this->printNotice( 'warning', __( 'Nothing to check yet: enter a Lightning address or a BOLT12 offer and try again.', 'self-custody-donations-for-bitcoin' ) );
        } elseif ( $general !== '' ) {
            $this->printNotice( 'error', __( 'The check could not run because the saved settings are not usable yet. The Status box says what to fix.', 'self-custody-donations-for-bitcoin' ) );
        }
        $address = $get( 'bd_ln_address' );
        if ( $address !== '' && $address !== 'none' ) {
            $this->printNotice( $address === 'ok' ? 'success' : 'error', $this->lightningAddressResult( $address, (int) $get( 'bd_ln_status' ) ) );
        }
        $offer = $get( 'bd_ln_offer' );
        if ( $offer === 'valid' ) {
            $this->printNotice( 'success', __( 'The BOLT12 offer looks valid. Nothing more can be tested, because an offer has no server to ask.', 'self-custody-donations-for-bitcoin' ) );
        } elseif ( $offer === 'invalid' ) {
            $this->printNotice( 'error', __( 'The BOLT12 offer is not valid. Copy it again from your Lightning wallet; it starts with lno1. The Status box has details.', 'self-custody-donations-for-bitcoin' ) );
        }
    }

    private function lightningAddressResult( string $kind, int $status ): string
    {
        return match ( $kind ) {
            'ok' => __( 'The Lightning address works: its provider answered and is ready to receive payments.', 'self-custody-donations-for-bitcoin' ),
            'format' => __( 'The Lightning address is not valid. It should look like an email address, for example you@example.com.', 'self-custody-donations-for-bitcoin' ),
            'unreachable' => __( 'The Lightning address does not work: your website could not reach its provider. Check the part after the @, or try again later.', 'self-custody-donations-for-bitcoin' ),
            'http_status' => __( 'The Lightning address does not work: its provider does not know this name. Check the part before the @.', 'self-custody-donations-for-bitcoin' ),
            /* translators: %d: HTTP status code the provider answered with */
            'http_error' => sprintf( __( 'The Lightning address does not work right now: its provider answered with an error (HTTP %d). Try again later or ask your provider.', 'self-custody-donations-for-bitcoin' ), $status ),
            'http_redirect' => __( 'The Lightning address does not work right now: its provider redirects the request, which is not allowed for Lightning addresses. Ask your provider.', 'self-custody-donations-for-bitcoin' ),
            'not_json' => __( 'The Lightning address does not work: its provider answered, but not with a payment request. Check that it is a Lightning address from your wallet or service.', 'self-custody-donations-for-bitcoin' ),
            'lnurl_error' => __( 'The Lightning address does not work: its provider answered with an error. Check the address or ask your provider.', 'self-custody-donations-for-bitcoin' ),
            'not_pay_request' => __( 'The Lightning address does not work: its provider answered, but not with a payment request. Check that it is a Lightning address from your wallet or service.', 'self-custody-donations-for-bitcoin' ),
            'no_callback' => __( 'The Lightning address does not work: the answer of its provider is incomplete (it does not say where to send payments). Ask your provider.', 'self-custody-donations-for-bitcoin' ),
            default => __( 'The Lightning address does not work: the answer of its provider is incomplete (it does not say which amounts it accepts). Ask your provider.', 'self-custody-donations-for-bitcoin' ),
        };
    }

    private function printNotice( string $type, string $text ): void
    {
        printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $type ), esc_html( $text ) );
    }

    private function renderEnvironmentNotices(): void
    {
        if ( $this->shortcode->isTakenByOther() ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another plugin already uses the shortcode [bitcoin_donate], so it will not show this widget. Use the "Bitcoin Donation" block instead.', 'self-custody-donations-for-bitcoin' ) . '</p></div>';
        }
    }

    private function renderGetStarted(): void
    {
        echo '<div class="postbox"><div class="postbox-header"><h2 class="hndle">' . esc_html__( 'Get started', 'self-custody-donations-for-bitcoin' ) . '</h2></div><div class="inside"><ol>';
        echo '<li>' . esc_html__( 'Choose the network and where your on-chain addresses come from.', 'self-custody-donations-for-bitcoin' ) . '</li>';
        echo '<li>' . esc_html__( 'Paste your wallet, address list or single address, and save.', 'self-custody-donations-for-bitcoin' ) . '</li>';
        echo '<li>' . esc_html__( 'Compare the first addresses shown in the Status box with your wallet, and confirm them.', 'self-custody-donations-for-bitcoin' ) . '</li>';
        echo '</ol><p>' . esc_html__( 'Only want Lightning? Leave the on-chain source empty and fill in a Lightning field.', 'self-custody-donations-for-bitcoin' ) . '</p>';
        if ( is_readable( $this->plugin->path( self::DEMO_FILE ) ) ) {
            echo '<p><strong>' . esc_html__( 'Try it on signet first.', 'self-custody-donations-for-bitcoin' ) . '</strong> '
                . esc_html__( 'Signet is a test network. One click fills in a list of public signet test addresses (test addresses, not real money) and switches the network to signet. You can replace them with your own later.', 'self-custody-donations-for-bitcoin' ) . '</p>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="' . esc_attr( self::DEMO_ACTION ) . '">';
            wp_nonce_field( self::DEMO_ACTION, 'bd_demo_nonce' );
            submit_button( __( 'Fill in the signet test addresses', 'self-custody-donations-for-bitcoin' ), 'secondary', 'submit', false );
            echo '</form>';
        }
        echo '</div></div>';
    }

    /** @param array<string, string> $s */
    private function renderForm( array $s ): void
    {
        $name = Runtime::SETTINGS_OPTION;
        echo '<form method="post" action="options.php">';
        settings_fields( Settings::GROUP );
        // First submit in DOM order is the form's default button, so Enter in a text field only saves.
        submit_button( '', 'screen-reader-text', 'submit', false, array( 'id' => 'bd-default-save', 'tabindex' => '-1', 'aria-hidden' => 'true' ) );

        echo '<h2>' . esc_html__( 'On-chain', 'self-custody-donations-for-bitcoin' ) . '</h2>';
        echo '<table class="form-table" role="presentation">';
        echo '<tr><th scope="row"><label for="bd-network">' . esc_html__( 'Network', 'self-custody-donations-for-bitcoin' ) . '</label></th><td><select id="bd-network" name="' . esc_attr( $name ) . '[network]">';
        foreach ( [ 'mainnet' => __( 'Bitcoin (mainnet)', 'self-custody-donations-for-bitcoin' ), 'testnet4' => 'testnet4', 'signet' => 'signet' ] as $value => $label ) {
            printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $s['network'], $value, false ), esc_html( $label ) );
        }
        echo '</select></td></tr>';
        echo '<tr><th scope="row">' . esc_html__( 'Source of on-chain addresses', 'self-custody-donations-for-bitcoin' ) . '</th><td><fieldset id="bd-source-choice"><legend class="screen-reader-text"><span>' . esc_html__( 'Source of on-chain addresses', 'self-custody-donations-for-bitcoin' ) . '</span></legend>';
        $sources = [
            'wallet' => __( 'Wallet (descriptor, xpub or wallet backup)', 'self-custody-donations-for-bitcoin' ),
            'list' => __( 'Address list', 'self-custody-donations-for-bitcoin' ),
            'address' => __( 'Single fixed address', 'self-custody-donations-for-bitcoin' ),
        ];
        $walletUsable = extension_loaded( 'gmp' ); // a wallet needs GMP; an address list and a fixed address do not
        $chosen = ! $walletUsable && $s['mode'] === 'wallet' && trim( $s['wallet'] ) === '' ? 'list' : $s['mode']; // no checked-but-disabled radio when there is no wallet text to keep
        foreach ( $sources as $value => $label ) {
            $unusable = $value === 'wallet' && ! $walletUsable;
            printf( '<label><input type="radio" name="%s[mode]" value="%s" %s %s> %s</label>', esc_attr( $name ), esc_attr( $value ), checked( $chosen, $value, false ), $unusable ? 'disabled' : '', esc_html( $label ) );
            if ( $unusable ) {
                echo ' <span class="description">' . esc_html__( 'Needs the PHP extension GMP, missing on this server; use an address list instead.', 'self-custody-donations-for-bitcoin' ) . '</span>';
            }
            echo '<br>';
        }
        echo '</fieldset><p class="description">' . esc_html__( 'The text of a source you do not choose stays saved but is not used. Leave the chosen source empty to offer Lightning only.', 'self-custody-donations-for-bitcoin' ) . '</p></td></tr>';
        echo '</table>';

        echo '<div data-bd-source="wallet"><h3 data-bd-heading>' . esc_html__( 'Wallet', 'self-custody-donations-for-bitcoin' ) . '</h3><table class="form-table" role="presentation">';
        $this->textareaRow( 'wallet', __( 'Wallet', 'self-custody-donations-for-bitcoin' ), $s['wallet'], __( 'Paste an output descriptor, the contents of a multisig wallet backup (BSMS, Coldcard, Sparrow) or a bare xpub/tpub/ypub/zpub. Public keys only: private keys are refused.', 'self-custody-donations-for-bitcoin' ) );
        echo '<tr data-bd-script-type><th scope="row"><label for="bd-script-type">' . esc_html__( 'Address type', 'self-custody-donations-for-bitcoin' ) . '</label></th><td><select id="bd-script-type" name="' . esc_attr( $name ) . '[script_type]">';
        $types = [
            'wpkh' => __( 'Native SegWit (bc1q...)', 'self-custody-donations-for-bitcoin' ),
            'sh-wpkh' => __( 'Wrapped SegWit (3...)', 'self-custody-donations-for-bitcoin' ),
            'pkh' => __( 'Legacy (1...)', 'self-custody-donations-for-bitcoin' ),
            'tr' => __( 'Taproot (bc1p...)', 'self-custody-donations-for-bitcoin' ),
        ];
        foreach ( $types as $value => $label ) {
            printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $s['script_type'], $value, false ), esc_html( $label ) );
        }
        echo '</select><p class="description">' . esc_html__( 'A bare xpub or tpub does not say which kind of addresses your wallet uses. If the addresses shown in the Status box do not match your wallet, change this. ypub, zpub, descriptors and backups decide it themselves.', 'self-custody-donations-for-bitcoin' ) . '</p></td></tr>';
        echo '</table></div>';

        echo '<div data-bd-source="list"><h3 data-bd-heading>' . esc_html__( 'Address list', 'self-custody-donations-for-bitcoin' ) . '</h3><table class="form-table" role="presentation">';
        $this->textareaRow( 'addresses', __( 'Address list', 'self-custody-donations-for-bitcoin' ), $s['addresses'], __( 'One address per line. The widget moves to the next one after a payment.', 'self-custody-donations-for-bitcoin' ) );
        echo '</table></div>';

        echo '<div data-bd-source="address"><h3 data-bd-heading>' . esc_html__( 'Single fixed address', 'self-custody-donations-for-bitcoin' ) . '</h3><table class="form-table" role="presentation">';
        $this->lightningRow( 'address', __( 'Fixed address', 'self-custody-donations-for-bitcoin' ), $s['address'], 'bc1q...', __( 'One address that is always shown, even after it received payments. Simple, but every donation can be linked to it publicly. Nothing is checked, so no payment-check service is contacted.', 'self-custody-donations-for-bitcoin' ) );
        echo '</table></div>';

        echo '<h2>' . esc_html__( 'Lightning', 'self-custody-donations-for-bitcoin' ) . '</h2><p class="description">' . esc_html__( 'Optional. Fill in a field to offer Lightning. It needs no confirmation of its own and only its format is checked. With Lightning only it is shown as soon as it is saved; with an on-chain source it is shown together with the on-chain addresses, once you have confirmed those.', 'self-custody-donations-for-bitcoin' ) . '</p><table class="form-table" role="presentation">';
        $this->lightningRow( 'lightning_address', __( 'Lightning address (LNURL)', 'self-custody-donations-for-bitcoin' ), $s['lightning_address'], 'you@example.com', __( 'Looks like an email address. Shown as text with a copy button and as a QR code.', 'self-custody-donations-for-bitcoin' ) );
        // A submit button of this form: the settings are saved first, then the saved address is checked (see Settings). The script hides the row while the field is empty.
        if ( Settings::canChangeService() ) { // the check makes the server contact a host the owner chose: on a network of sites only its administrator may do that
            echo '<tr data-bd-lightning-check><th scope="row"></th><td>';
            echo '<button type="submit" name="' . esc_attr( Settings::CHECK_LIGHTNING_FIELD ) . '" value="1" class="button">' . esc_html__( 'Check Lightning address', 'self-custody-donations-for-bitcoin' ) . '</button>';
            echo '<p class="description">' . esc_html__( 'Checks that your Lightning address really works: your website asks the address\'s provider once whether it can receive payments.', 'self-custody-donations-for-bitcoin' ) . '</p></td></tr>';
        }
        $this->lightningRow( 'bolt12_offer', __( 'BOLT12 offer', 'self-custody-donations-for-bitcoin' ), $s['bolt12_offer'], 'lno1...', __( 'A reusable offer from your Lightning wallet, starting with lno1. Shown as its own QR code. Only its format is checked; it is never fetched.', 'self-custody-donations-for-bitcoin' ) );
        echo '</table>';

        echo '<h2>' . esc_html__( 'Shown to donors', 'self-custody-donations-for-bitcoin' ) . '</h2><table class="form-table" role="presentation">';
        echo '<tr><th scope="row"><label for="bd-label">' . esc_html__( 'Payment description', 'self-custody-donations-for-bitcoin' ) . '</label></th><td>';
        printf( '<input type="text" id="bd-label" class="regular-text" name="%s[label]" value="%s" placeholder="%s">', esc_attr( $name ), esc_attr( $s['label'] ), esc_attr( (string) get_bloginfo( 'name' ) ) );
        echo '<p class="description">' . esc_html__( 'A short note that travels with the on-chain payment request (the label of the bitcoin: link and QR code). Donors\' wallets usually show it next to the address when they pay. It is also shown as one quiet line under the title of the donation dialog. It is not part of a Lightning payment. Default: your site name.', 'self-custody-donations-for-bitcoin' ) . '</p></td></tr>';
        echo '<tr><th scope="row"><label for="bd-button-text">' . esc_html__( 'Button text', 'self-custody-donations-for-bitcoin' ) . '</label></th><td>';
        printf( '<input type="text" id="bd-button-text" class="regular-text" name="%s[button_text]" value="%s" maxlength="%d">', esc_attr( $name ), esc_attr( $s['button_text'] ), (int) SettingsSanitizer::MAX_BUTTON_CHARS );
        echo '<p class="description">' . esc_html__( 'The text on the button that opens the donation dialog, for example "Support us". Leave it empty to use the built-in text, which is shown in the language of the page. A single block or shortcode can have its own text: [bitcoin_donate button="Buy us a coffee"].', 'self-custody-donations-for-bitcoin' ) . '</p></td></tr>';
        echo '</table>';

        $this->renderServiceSection( $s );
        submit_button();
        echo '</form>';
        echo '<form id="bd-test-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::TEST_ACTION ) . '">';
        wp_nonce_field( self::TEST_ACTION, 'bd_test_nonce' );
        echo '</form>';
    }

    /**
     * The collapsed "Payment check (advanced)" part: what the service is, what it sees, which one to use.
     * @param array<string, string> $s
     */
    private function renderServiceSection( array $s ): void
    {
        $name = Runtime::SETTINGS_OPTION;
        $canService = Settings::canChangeService();
        echo '<details class="bd-advanced"><summary><strong>' . esc_html__( 'Payment check (advanced)', 'self-custody-donations-for-bitcoin' ) . '</strong></summary>';
        echo '<p>' . esc_html__( 'To move to the next address after a payment, your server asks a payment-check service (an Esplora API) whether the address on display has received a payment. Only that address is sent, never your wallet key or descriptor. The service sees your server\'s IP address, not your site address, and visitors\' browsers never contact it. Nothing is contacted until you save these settings.', 'self-custody-donations-for-bitcoin' ) . '</p>';
        if ( ! $this->runtime->checksPayments( $s ) ) {
            echo '<p>' . esc_html__( 'With the current source no payment-check service is contacted.', 'self-custody-donations-for-bitcoin' ) . '</p>';
        }
        $url = $s['esplora'] === 'custom' && $s['esplora_url'] !== '' ? $s['esplora_url'] : 'https://mempool.space/';
        if ( $url === 'https://mempool.space/' ) {
            echo '<p>' . sprintf(
                /* translators: 1: link to the terms of service, 2: link to the privacy policy */
                esc_html__( 'mempool.space: %1$s, %2$s.', 'self-custody-donations-for-bitcoin' ),
                '<a href="https://mempool.space/terms-of-service" target="_blank" rel="noopener">' . esc_html__( 'terms of service', 'self-custody-donations-for-bitcoin' ) . '</a>',
                '<a href="https://mempool.space/privacy-policy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'self-custody-donations-for-bitcoin' ) . '</a>'
            ) . '</p>';
        }
        echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Service', 'self-custody-donations-for-bitcoin' ) . '</th><td><fieldset><legend class="screen-reader-text"><span>' . esc_html__( 'Payment-check service', 'self-custody-donations-for-bitcoin' ) . '</span></legend>';
        printf( '<label><input type="radio" name="%s[esplora]" value="default" %s> %s</label><br>', esc_attr( $name ), checked( $s['esplora'], 'default', false ), esc_html__( 'mempool.space (default)', 'self-custody-donations-for-bitcoin' ) );
        printf( '<label><input type="radio" name="%s[esplora]" value="custom" %s %s> %s</label><br>', esc_attr( $name ), checked( $s['esplora'], 'custom', false ), $canService ? '' : 'disabled', esc_html__( 'Your own Esplora instance:', 'self-custody-donations-for-bitcoin' ) );
        if ( $canService ) {
            printf( '<label class="screen-reader-text" for="bd-esplora-url">%s</label><input type="url" id="bd-esplora-url" class="regular-text" name="%s[esplora_url]" value="%s" placeholder="https://">', esc_html__( 'Address of your own Esplora instance', 'self-custody-donations-for-bitcoin' ), esc_attr( $name ), esc_attr( $s['esplora_url'] ) );
        } else {
            echo '<p class="description">' . esc_html__( 'On a network of sites only the network administrator can enter the address of an own instance.', 'self-custody-donations-for-bitcoin' ) . '</p>';
        }
        echo '</fieldset></td></tr><tr><th scope="row">' . esc_html__( 'Test connection', 'self-custody-donations-for-bitcoin' ) . '</th><td>';
        echo '<button type="submit" form="bd-test-form" class="button">' . esc_html__( 'Test connection', 'self-custody-donations-for-bitcoin' ) . '</button>';
        echo '<p class="description">' . esc_html__( 'Asks the service once about the first address, using the settings as last saved.', 'self-custody-donations-for-bitcoin' ) . '</p></td></tr></table></details>';
    }

    private function lightningRow( string $key, string $title, string $value, string $placeholder, string $help ): void
    {
        printf(
            '<tr><th scope="row"><label for="bd-%7$s">%2$s</label></th><td><input type="text" id="bd-%7$s" name="%3$s[%1$s]" value="%4$s" placeholder="%5$s" class="large-text code" spellcheck="false" autocomplete="off"><p class="description">%6$s</p></td></tr>',
            esc_attr( $key ),
            esc_html( $title ),
            esc_attr( Runtime::SETTINGS_OPTION ),
            esc_attr( $value ),
            esc_attr( $placeholder ),
            esc_html( $help ),
            esc_attr( str_replace( '_', '-', $key ) )
        );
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

    /**
     * The Status box: what visitors see, what waits, the payment check, and the confirmation form while something is pending.
     *
     * @param array<string, string> $settings
     * @param array<string, mixed> $inspection
     * @param array<string, mixed> $status
     */
    private function renderStatus( array $settings, array $inspection, array $status ): void
    {
        echo '<div class="postbox"><div class="postbox-header"><h2 class="hndle">' . esc_html__( 'Status', 'self-custody-donations-for-bitcoin' ) . '</h2></div><div class="inside">';
        $this->renderStatusNotices( $settings, $inspection, $status );
        echo '<table class="form-table" role="presentation">';
        $this->statusRow( __( 'Visitors currently see', 'self-custody-donations-for-bitcoin' ), $this->visibleText( $inspection, $status ) );
        $this->statusRow( __( 'Waiting', 'self-custody-donations-for-bitcoin' ), $this->waitingText( $status ) );
        $this->statusRow( __( 'Payment check', 'self-custody-donations-for-bitcoin' ), $this->checkText( $status ) );
        $checked = $status['check'] !== 'static'; // a fixed address or Lightning only: no payment check, so nothing to explain about it
        if ( $checked ) {
            $this->statusRow( __( 'How checks run', 'self-custody-donations-for-bitcoin' ), __( 'In the background through WP-Cron, about once a minute. WP-Cron is triggered by visits to your site, so on a quiet site a real server cron job is more reliable.', 'self-custody-donations-for-bitcoin' ) );
        }
        echo '</table>';
        if ( $checked ) {
            echo '<p class="description">' . esc_html__( 'Possible payment-check states: not started, never ran yet, working, payment service unreachable (the last known address stays on display), not needed.', 'self-custody-donations-for-bitcoin' ) . '</p>';
        }
        echo '<p class="description">' . esc_html__( 'Changing the source of addresses or the network starts the check again: the plugin checks the new address first and shows it to visitors only when that check has run.', 'self-custody-donations-for-bitcoin' ) . '</p>';
        if ( $inspection['state'] === 'ok' && $inspection['report']['pending'] !== [] ) {
            $this->renderConfirmation( $inspection['report'] );
        }
        echo '</div></div>';
    }

    /**
     * Problems (red) and what waits for the owner (yellow) stand out at the top of the box in WordPress's own notice
     * styles; a normal state shows nothing here.
     *
     * @param array<string, string> $settings
     * @param array<string, mixed> $inspection
     * @param array<string, mixed> $status
     */
    private function renderStatusNotices( array $settings, array $inspection, array $status ): void
    {
        $notices = [];
        $format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        if ( ! extension_loaded( 'gmp' ) && $settings['mode'] === 'wallet' && $this->runtime->hasOnchainInput( $settings ) ) {
            $notices[] = [ 'error', __( 'The PHP extension GMP is missing on this server, so the chosen wallet cannot be used. Choose "Address list" instead: export a list of addresses from your wallet and paste it. That source works without GMP.', 'self-custody-donations-for-bitcoin' ) ];
        } elseif ( $inspection['state'] === 'error' ) {
            // Core messages are technical and in English; they never contain key material.
            /* translators: %s: technical error message from the bitcoin donations library, in English */
            $notices[] = [ 'error', sprintf( __( 'The settings cannot be used (%s).', 'self-custody-donations-for-bitcoin' ), (string) $inspection['message'] ) ];
        }
        if ( $inspection['state'] === 'ok' ) {
            foreach ( $inspection['report']['warnings'] as $warning ) {
                $notices[] = [ 'warning', (string) $warning ];
            }
            if ( $inspection['report']['lightning_error'] !== null ) {
                // Core messages are technical and in English; they never contain the value.
                /* translators: %s: technical error message from the bitcoin donations library, in English */
                $notices[] = [ 'error', sprintf( __( 'The Lightning entry cannot be used and is ignored (the on-chain donation widget is not affected): %s', 'self-custody-donations-for-bitcoin' ), (string) $inspection['report']['lightning_error'] ) ];
            }
        }
        if ( $status['check'] === 'failing' ) {
            /* translators: 1: short error code, 2: date and time since when it fails */
            $notices[] = [ 'error', sprintf( __( 'Payment service unreachable (%1$s) since %2$s. The last known address stays on display.', 'self-custody-donations-for-bitcoin' ), (string) $status['kind'], $status['since'] === null ? '?' : wp_date( $format, $status['since'] ) ) ];
        } elseif ( $status['check'] === 'storage' ) {
            $notices[] = [ 'error', __( 'The state storage cannot be written, so nothing is checked.', 'self-custody-donations-for-bitcoin' ) ];
        }
        if ( $status['exhausted'] ) {
            $notices[] = [ 'error', __( 'The address list is used up: add more addresses.', 'self-custody-donations-for-bitcoin' ) ];
        }
        if ( in_array( 'onchain', $status['pending'], true ) ) {
            $notices[] = [ 'warning', __( 'Waiting for you: visitors see nothing until you confirm the first addresses. Compare the addresses below with your wallet, type the last characters of the last one as asked, and press Confirm.', 'self-custody-donations-for-bitcoin' ) ];
        }
        if ( $status['cron_stalled'] ) {
            /* translators: %s: example crontab line with the address of this site; keep it unchanged */
            $notices[] = [ 'warning', sprintf( __( 'Background payment checks do not seem to run. WordPress runs them when someone visits your site (WP-Cron), which does not work on very quiet sites or on hosts that block a site from calling itself. Fix: set up a real server cron job that calls wp-cron.php every minute, for example: %s - or ask your hosting provider to do it.', 'self-custody-donations-for-bitcoin' ), '* * * * * curl -s ' . site_url( 'wp-cron.php' ) . ' > /dev/null' ) ];
        }
        foreach ( $notices as [ $type, $text ] ) {
            printf( '<div class="notice notice-%s inline"><p>%s</p></div>', esc_attr( $type ), esc_html( $text ) );
        }
    }

    private function statusRow( string $title, string $text ): void
    {
        echo '<tr><th scope="row">' . esc_html( $title ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
    }

    /**
     * @param array<string, mixed> $inspection
     * @param array<string, mixed> $status
     */
    private function visibleText( array $inspection, array $status ): string
    {
        if ( $inspection['state'] === 'unconfigured' ) {
            return __( 'Nothing: no on-chain source or Lightning entry has been entered yet.', 'self-custody-donations-for-bitcoin' );
        }
        if ( $inspection['state'] === 'error' ) {
            return __( 'Nothing: the settings cannot be used, see the message above.', 'self-custody-donations-for-bitcoin' );
        }
        $tab = $status['lightning_too'] ? ' ' . __( 'The Lightning tab is shown as well.', 'self-custody-donations-for-bitcoin' ) : '';
        return match ( $status['visible'] ) {
            /* translators: %d: position of the address in the wallet or list */
            'onchain' => sprintf( __( 'On-chain address number %d.', 'self-custody-donations-for-bitcoin' ), (int) $status['index'] ) . $tab,
            'fixed' => __( 'Your single fixed on-chain address.', 'self-custody-donations-for-bitcoin' ) . $tab,
            'lightning' => __( 'Lightning only: your Lightning entries, no on-chain address.', 'self-custody-donations-for-bitcoin' ),
            default => $this->hiddenReason( $status ),
        };
    }

    /**
     * Why the widget is hidden while nothing is shown: either the owner must act, or the first check runs by itself.
     *
     * @param array<string, mixed> $status
     */
    private function hiddenReason( array $status ): string
    {
        if ( in_array( 'onchain', $status['pending'], true ) ) {
            return __( 'Nothing yet: the widget stays hidden until you confirm the first addresses, see below.', 'self-custody-donations-for-bitcoin' );
        }
        if ( $status['check'] === 'first' ) {
            return __( 'Nothing yet: the first payment check has not run. It runs automatically on the next visit to your site, usually within a minute.', 'self-custody-donations-for-bitcoin' );
        }
        return __( 'Nothing: the widget is hidden until the payment check works, see the message above.', 'self-custody-donations-for-bitcoin' );
    }

    /**
     * What the owner has to do: only the confirmation; the payment check runs by itself.
     *
     * @param array<string, mixed> $status
     */
    private function waitingText( array $status ): string
    {
        return in_array( 'onchain', $status['pending'], true )
            ? __( 'Your confirmation of the first on-chain addresses, see below.', 'self-custody-donations-for-bitcoin' )
            : __( 'Nothing from you.', 'self-custody-donations-for-bitcoin' );
    }

    /** @param array<string, mixed> $status */
    private function checkText( array $status ): string
    {
        $format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        $last = $status['checked_at'] === null ? '' : wp_date( $format, $status['checked_at'] );
        if ( $status['check'] === 'working' && $last !== '' ) {
            /* translators: %s: date and time of the last check */
            return sprintf( __( 'Working. Last check: %s.', 'self-custody-donations-for-bitcoin' ), $last );
        }
        return match ( $status['check'] ) {
            'unconfirmed' => __( 'Not started. It begins once you have confirmed the addresses.', 'self-custody-donations-for-bitcoin' ),
            'static' => __( 'Not needed. This setup has no changing address, so no payment-check service is asked.', 'self-custody-donations-for-bitcoin' ),
            'first' => __( 'Never ran yet. The first check starts in the background shortly.', 'self-custody-donations-for-bitcoin' ),
            'working' => __( 'Working.', 'self-custody-donations-for-bitcoin' ),
            'storage' => __( 'Not working, see the message above.', 'self-custody-donations-for-bitcoin' ),
            'failing' => __( 'Not working, see the message above.', 'self-custody-donations-for-bitcoin' ),
            default => __( 'Not started.', 'self-custody-donations-for-bitcoin' ),
        };
    }

    /** @param array<string, mixed> $report */
    private function renderConfirmation( array $report ): void
    {
        /* translators: 1: description of address type and derivation path, 2: network name */
        echo '<p>' . sprintf( esc_html__( 'Used: %1$s on %2$s.', 'self-custody-donations-for-bitcoin' ), esc_html( (string) $report['description'] ), esc_html( (string) $report['network'] ) ) . '</p>';
        if ( $report['script_type_note'] !== null ) {
            // Core message, technical and in English, without key material.
            echo '<p>' . esc_html( $report['script_type_note'] ) . '</p>';
        }
        echo '<p>' . esc_html__( 'Compare these with your wallet (the first receive addresses):', 'self-custody-donations-for-bitcoin' ) . '</p><ol>';
        foreach ( $report['addresses'] as $entry ) {
            echo '<li><code>' . esc_html( (string) $entry ) . '</code></li>';
        }
        echo '</ol>';
        $test = $report['esplora_test'];
        if ( $test !== null ) {
            if ( $test['ok'] ) {
                $testText = __( 'Test connection to the payment-check service: works.', 'self-custody-donations-for-bitcoin' );
            } elseif ( $test['kind'] === 'busy' ) {
                $testText = __( 'Test connection to the payment-check service: another request is running it, reload in a moment.', 'self-custody-donations-for-bitcoin' );
            } elseif ( $test['kind'] === 'storage' ) {
                $testText = __( 'Test connection to the payment-check service: not tested, the state storage cannot be written.', 'self-custody-donations-for-bitcoin' );
            } else {
                /* translators: %s: short error code */
                $testText = sprintf( __( 'Test connection to the payment-check service: failed (%s).', 'self-custody-donations-for-bitcoin' ), (string) $test['kind'] );
            }
            echo '<p>' . esc_html( $testText ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr( self::CONFIRM_ACTION ) . '">';
        wp_nonce_field( self::CONFIRM_ACTION );
        echo '<input type="hidden" name="bd_digest" value="' . esc_attr( (string) $report['digest'] ) . '">';
        $this->renderConfirmField( count( $report['addresses'] ) );
        submit_button( __( 'Confirm', 'self-custody-donations-for-bitcoin' ), 'primary', 'submit', false );
        echo '</form>';
    }

    /** @param int $position position of the last listed address (the one whose ending is typed) */
    private function renderConfirmField( int $position ): void
    {
        /* translators: 1: number of characters to type, 2: position of the address in the list above */
        $label = sprintf( __( 'Type the last %1$d characters of address number %2$d, as your wallet shows it:', 'self-custody-donations-for-bitcoin' ), Config::CONFIRM_SUFFIX_LENGTH, $position );
        echo '<p><label for="bd-confirm-onchain">' . esc_html( $label ) . '</label> <input type="text" id="bd-confirm-onchain" name="' . esc_attr( self::CONFIRM_FIELDS['onchain'] )
            . '" maxlength="' . (int) Config::CONFIRM_SUFFIX_LENGTH . '" size="8" autocomplete="off" spellcheck="false"></p>';
    }
}
