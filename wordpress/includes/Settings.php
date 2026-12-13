<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** Registers the settings with the Settings API and turns the sanitizer's problem codes into messages. */
final class Settings
{
    public const GROUP = 'bitcoin_donations';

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
        $result = SettingsSanitizer::sanitize( is_array( $input ) ? $input : [], get_option( Runtime::SETTINGS_OPTION, null ), self::canChangeService() );
        foreach ( $result['problems'] as $code ) {
            add_settings_error( Runtime::SETTINGS_OPTION, $code, $this->message( $code ), $code === 'esplora_url_http' ? 'warning' : 'error' );
        }
        $problem = $this->runtime->validate( $result['value'] );
        if ( $problem !== null ) {
            // The core's message is technical and stays in English (it is shared with the standalone component).
            add_settings_error( Runtime::SETTINGS_OPTION, 'wallet_invalid', sprintf(
                /* translators: %s: technical error message from the bitcoin donations library, in English */
                __( 'The wallet or address input was saved, but cannot be used: %s', 'self-hosted-bitcoin-donations' ),
                $problem
            ), 'error' );
        }
        return $result['value'];
    }

    private function message( string $code ): string
    {
        $messages = [
            'wallet_too_long' => __( 'The wallet text is too long and was not saved.', 'self-hosted-bitcoin-donations' ),
            'addresses_too_long' => __( 'The address list is too long and was not saved.', 'self-hosted-bitcoin-donations' ),
            'esplora_url_required' => __( 'Enter the address of your own Esplora instance, or choose the default service.', 'self-hosted-bitcoin-donations' ),
            'esplora_url_invalid' => __( 'The service address must be a plain http or https URL. The previous choice was kept.', 'self-hosted-bitcoin-donations' ),
            'esplora_url_http' => __( 'The service address uses http without encryption. Use https unless the service is on a trusted private network.', 'self-hosted-bitcoin-donations' ),
        ];
        return $messages[ $code ] ?? __( 'A setting could not be saved.', 'self-hosted-bitcoin-donations' );
    }
}
