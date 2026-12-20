<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** Registers the settings with the Settings API and turns the sanitizer's problem codes into messages. */
final class Settings
{
    public const GROUP = 'bitcoin_donations';
    /** Name of the "Check Lightning address" submit button, which is part of the settings form. */
    public const CHECK_LIGHTNING_FIELD = 'bd_check_lightning';

    /** Set while saving the form when the owner pressed the check button; options.php has verified nonce and capability by then. */
    private bool $checkLightningRequested = false;

    public function __construct( private readonly Runtime $runtime )
    {
    }

    public function register(): void
    {
        register_setting( self::GROUP, Runtime::SETTINGS_OPTION, [
            'type' => 'array',
            'sanitize_callback' => [ $this, 'sanitize' ],
            'default' => SettingsSanitizer::defaults(),
            'show_in_rest' => false,
        ] );
        add_filter( 'wp_redirect', [ $this, 'addLightningCheckToRedirect' ] );
    }

    /**
     * After the Settings API saved the form, the "Check Lightning address" button runs the one check on the value that
     * was just saved and passes the verdict to the settings page in the redirect (the page shows it once).
     */
    public function addLightningCheckToRedirect( string $location ): string
    {
        if ( ! $this->checkLightningRequested || ! str_contains( $location, 'page=' . Plugin::SETTINGS_PAGE ) ) {
            return $location;
        }
        $this->checkLightningRequested = false;
        $result = self::canChangeService() ? $this->runtime->checkLightning() : 'not_allowed'; // on a network of sites only its administrator may make the server contact a chosen host
        $args = is_array( $result ) ? [ 'bd_ln_address' => $result['address'], 'bd_ln_offer' => $result['offer'], 'bd_ln_status' => $result['status'] ?? null ] : [ 'bd_ln' => $result ];
        $args['bd_ln_key'] = $this->runtime->lightningCheckKey();
        return add_query_arg( $args, $location );
    }

    /** Whether the current user may choose the payment-check service (on a network of sites: only the network administrator). */
    public static function canChangeService(): bool
    {
        return ! is_multisite() || current_user_can( 'manage_network_options' );
    }

    /**
     * @param mixed $input the submitted form values (already unslashed by options.php)
     * @return array<string, string>
     */
    public function sanitize( mixed $input ): array
    {
        $this->checkLightningRequested = isset( $_POST[ self::CHECK_LIGHTNING_FIELD ] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php verified the nonce before the sanitize callback runs
        $result = SettingsSanitizer::sanitize( is_array( $input ) ? $input : [], get_option( Runtime::SETTINGS_OPTION, null ), self::canChangeService() );
        foreach ( $result['problems'] as $code ) {
            add_settings_error( Runtime::SETTINGS_OPTION, $code, $this->message( $code ), $code === 'esplora_url_http' ? 'warning' : 'error' );
        }
        $problem = $this->runtime->validate( $result['value'] );
        if ( $problem !== null ) {
            // The core's message is technical and stays in English (it is shared with the standalone component).
            add_settings_error( Runtime::SETTINGS_OPTION, 'wallet_invalid', sprintf(
                /* translators: %s: technical error message from the bitcoin donations library, in English */
                __( 'The wallet or address input was saved, but cannot be used: %s', 'self-custody-donations-for-bitcoin' ),
                $problem
            ), 'error' );
        }
        $lightning = $this->runtime->validateLightning( $result['value'] );
        if ( $lightning !== null ) {
            add_settings_error( Runtime::SETTINGS_OPTION, 'lightning_invalid', sprintf(
                /* translators: %s: technical error message from the bitcoin donations library, in English */
                __( 'The Lightning entry was saved, but it is ignored until it is fixed (the on-chain donation widget is not affected): %s', 'self-custody-donations-for-bitcoin' ),
                $lightning
            ), 'error' );
        }
        return $result['value'];
    }

    private function message( string $code ): string
    {
        $messages = [
            'wallet_private_key' => __( 'The wallet text contains a private key. Private keys are never accepted or stored; enter public keys only. The previous wallet text was kept.', 'self-custody-donations-for-bitcoin' ),
            'addresses_private_key' => __( 'The address list contains a private key. Private keys are never accepted or stored; enter public addresses only. The previous list was kept.', 'self-custody-donations-for-bitcoin' ),
            'address_private_key' => __( 'The fixed address contains a private key. Private keys are never accepted or stored; enter a public address only. The previous address was kept.', 'self-custody-donations-for-bitcoin' ),
            'lightning_address_private_key' => __( 'The Lightning address contains a private key. Private keys are never accepted or stored. The previous Lightning address was kept.', 'self-custody-donations-for-bitcoin' ),
            'bolt12_offer_private_key' => __( 'The BOLT12 offer contains a private key. Private keys are never accepted or stored. The previous offer was kept.', 'self-custody-donations-for-bitcoin' ),
            'label_private_key' => __( 'The label contains a private key. Private keys are never accepted or stored. The previous label was kept.', 'self-custody-donations-for-bitcoin' ),
            'button_text_private_key' => __( 'The button text contains a private key. Private keys are never accepted or stored. The previous button text was kept.', 'self-custody-donations-for-bitcoin' ),
            'address_too_long' => __( 'The fixed address is too long and was not saved.', 'self-custody-donations-for-bitcoin' ),
            'wallet_too_long' => __( 'The wallet text is too long and was not saved.', 'self-custody-donations-for-bitcoin' ),
            'lightning_address_too_long' => __( 'The Lightning address is too long and was not saved.', 'self-custody-donations-for-bitcoin' ),
            'bolt12_offer_too_long' => __( 'The BOLT12 offer is too long and was not saved.', 'self-custody-donations-for-bitcoin' ),
            'addresses_too_long' => __( 'The address list is too long and was not saved.', 'self-custody-donations-for-bitcoin' ),
            'esplora_url_required' => __( 'Enter the address of your own Esplora instance, or choose the default service.', 'self-custody-donations-for-bitcoin' ),
            'esplora_url_invalid' => __( 'The service address must be a plain http or https URL. The previous choice was kept.', 'self-custody-donations-for-bitcoin' ),
            'esplora_url_http' => __( 'The service address uses http without encryption. Use https unless the service is on a trusted private network.', 'self-custody-donations-for-bitcoin' ),
        ];
        return $messages[ $code ] ?? __( 'A setting could not be saved.', 'self-custody-donations-for-bitcoin' );
    }
}
