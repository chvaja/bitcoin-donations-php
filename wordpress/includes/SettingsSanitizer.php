<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans what the settings form submits. A pure function without WordPress calls: (input, stored value) -> (new value,
 * problems). It only shapes the values; whether a wallet text is acceptable is decided by the core when the
 * configuration is built (see Runtime::validate()).
 *
 * The wallet and address texts are deliberately NOT passed through sanitize_text_field() or
 * sanitize_textarea_field(): they strip tags, which would destroy the "<0;1>" of a multipath descriptor. Instead
 * line endings are normalised, control characters removed and the length capped. The values are never printed
 * without escaping and never reach SQL except through the options API.
 */
final class SettingsSanitizer
{
    public const MAX_TEXT_BYTES = 65536;
    public const MAX_LABEL_CHARS = 100;
    public const MODES = [ 'wallet', 'list' ];
    public const NETWORKS = [ 'mainnet', 'testnet4', 'signet' ];
    public const SCRIPT_TYPES = [ '', 'pkh', 'wpkh', 'sh-wpkh', 'tr' ];
    public const SERVICES = [ 'default', 'custom' ];

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'mode' => 'wallet', 'wallet' => '', 'addresses' => '', 'script_type' => '', 'network' => 'mainnet',
            'esplora' => 'default', 'esplora_url' => '', 'label' => '',
        ];
    }

    /**
     * @param mixed $stored whatever the options table holds
     * @return array<string, string> every known key, nothing else
     */
    public static function withDefaults( mixed $stored ): array
    {
        $out = self::defaults();
        if ( is_array( $stored ) ) {
            foreach ( $out as $key => $default ) {
                if ( isset( $stored[ $key ] ) && is_string( $stored[ $key ] ) ) {
                    $out[ $key ] = $stored[ $key ];
                }
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $input already unslashed form values (options.php does that)
     * @param mixed $old the currently stored value
     * @param bool $canChangeService false when the user may not point the server at another host (multisite)
     * @return array{value: array<string, string>, problems: string[]} problems are codes, translated by the caller
     */
    public static function sanitize( array $input, mixed $old, bool $canChangeService ): array
    {
        $oldValue = self::withDefaults( $old );
        $value = $oldValue;
        $problems = [];

        foreach ( [ 'mode' => self::MODES, 'network' => self::NETWORKS, 'script_type' => self::SCRIPT_TYPES ] as $key => $allowed ) {
            if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) && in_array( $input[ $key ], $allowed, true ) ) {
                $value[ $key ] = $input[ $key ];
            }
        }
        foreach ( [ 'wallet', 'addresses' ] as $key ) {
            if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
                continue;
            }
            $text = self::cleanText( $input[ $key ] );
            if ( strlen( $text ) > self::MAX_TEXT_BYTES ) {
                $problems[] = $key . '_too_long';
            } else {
                $value[ $key ] = $text;
            }
        }
        if ( isset( $input['label'] ) && is_string( $input['label'] ) ) {
            $value['label'] = self::cleanLabel( $input['label'] );
        }
        $problems = array_merge( $problems, self::applyService( $value, $input, $oldValue, $canChangeService ) );

        return [ 'value' => $value, 'problems' => $problems ];
    }

    /**
     * @param array<string, string> $value
     * @param array<string, mixed> $input
     * @param array<string, string> $old
     * @return string[]
     */
    private static function applyService( array &$value, array $input, array $old, bool $canChange ): array
    {
        $wanted = isset( $input['esplora'] ) && is_string( $input['esplora'] ) && in_array( $input['esplora'], self::SERVICES, true )
            ? $input['esplora'] : $old['esplora'];
        if ( ! $canChange ) {
            // Switching back to the built-in service is always safe; pointing at another host is not.
            $value['esplora'] = $wanted === 'default' ? 'default' : $old['esplora'];
            return [];
        }
        $value['esplora'] = $wanted;
        if ( ! isset( $input['esplora_url'] ) || ! is_string( $input['esplora_url'] ) ) {
            return [];
        }
        $url = trim( $input['esplora_url'] );
        if ( $url === '' ) {
            $value['esplora_url'] = '';
            return $wanted === 'custom' ? [ 'esplora_url_required' ] : [];
        }
        if ( ! self::isPlainWebUrl( $url ) ) {
            $value['esplora'] = $old['esplora'];
            return [ 'esplora_url_invalid' ];
        }
        $value['esplora_url'] = $url;
        return stripos( $url, 'http://' ) === 0 && $wanted === 'custom' ? [ 'esplora_url_http' ] : [];
    }

    private static function cleanText( string $text ): string
    {
        $text = str_replace( [ "\r\n", "\r" ], "\n", $text );
        $text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
        return trim( $text );
    }

    private static function cleanLabel( string $label ): string
    {
        $label = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_strip_all_tags( $label ) ) );
        return preg_match( '/^.{0,' . self::MAX_LABEL_CHARS . '}/us', $label, $m ) === 1 ? $m[0] : '';
    }

    private static function isPlainWebUrl( string $url ): bool
    {
        if ( preg_match( '#^https?://[^\s<>"\'\\\\]+$#i', $url ) !== 1 ) {
            return false;
        }
        $parts = wp_parse_url( $url );
        return is_array( $parts ) && ( $parts['host'] ?? '' ) !== '' && ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
            && ! isset( $parts['fragment'] );
    }
}
