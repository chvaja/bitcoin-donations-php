<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

use BitcoinDonations\Descriptor\Descriptor;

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
 *
 * Anything that looks like a private key (see Descriptor::containsPrivateKey()) in a wallet, address or Lightning field is
 * refused: that field keeps its previous value, so key material never reaches the database.
 */
final class SettingsSanitizer
{
    public const MAX_TEXT_BYTES = 65536;
    public const MAX_LABEL_CHARS = 100;
    public const MAX_BUTTON_CHARS = 40;
    /** A little above the core's longest offer (Lightning::OFFER_MAX_LENGTH, 3000), so that the core, not this cap, explains an offer that is too long. */
    public const MAX_LIGHTNING_BYTES = 3100;
    /** On-chain source. Lightning-only is not a mode: it is an empty on-chain source with a Lightning entry (an old stored mode 'lightning' is migrated on read). */
    public const MODES = [ 'wallet', 'list', 'address' ];
    public const NETWORKS = [ 'mainnet', 'testnet4', 'signet' ];
    public const SCRIPT_TYPES = [ '', 'pkh', 'wpkh', 'sh-wpkh', 'tr' ];
    public const SERVICES = [ 'default', 'custom' ];
    /** Fields that hold text typed by the owner; none of them may ever hold a private key. */
    public const FREE_TEXT_FIELDS = [ 'wallet', 'addresses', 'address', 'lightning_address', 'bolt12_offer', 'label', 'button_text' ];

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'mode' => 'wallet', 'wallet' => '', 'addresses' => '', 'address' => '', 'script_type' => 'wpkh', 'network' => 'mainnet',
            'esplora' => 'default', 'esplora_url' => '', 'label' => '', 'button_text' => '', 'lightning_address' => '', 'bolt12_offer' => '',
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
                    // A key saved by an earlier version is dropped here, so it is neither used nor written back on the next save.
                    $out[ $key ] = in_array( $key, self::FREE_TEXT_FIELDS, true ) && Descriptor::containsPrivateKey( $stored[ $key ] ) ? $default : $stored[ $key ];
                }
            }
            if ( $out['mode'] === 'lightning' ) {
                // Legacy "Lightning only" mode: an empty on-chain source now means the same. The text of the old
                // wallet field was never used in that mode, so it must not start being used now.
                $out['mode'] = 'wallet';
                $out['wallet'] = '';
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
        foreach ( [ 'wallet', 'addresses', 'address' ] as $key ) {
            if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
                continue;
            }
            $text = self::cleanText( $input[ $key ] );
            if ( Descriptor::containsPrivateKey( $text ) ) {
                $problems[] = $key . '_private_key'; // never stored: the previous value stays
            } elseif ( strlen( $text ) > self::MAX_TEXT_BYTES ) {
                $problems[] = $key . '_too_long';
            } else {
                $value[ $key ] = $text;
            }
        }
        foreach ( [ 'lightning_address', 'bolt12_offer' ] as $key ) {
            if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
                continue;
            }
            // The core decides whether the entry is acceptable (a line break is refused there); here it is only capped.
            $line = self::cleanText( $input[ $key ] );
            if ( Descriptor::containsPrivateKey( $line ) ) {
                $problems[] = $key . '_private_key'; // never stored: the previous value stays
            } elseif ( strlen( $line ) > self::MAX_LIGHTNING_BYTES ) {
                $problems[] = $key . '_too_long';
            } else {
                $value[ $key ] = $line;
            }
        }
        foreach ( [ 'label' => self::MAX_LABEL_CHARS, 'button_text' => self::MAX_BUTTON_CHARS ] as $key => $maxChars ) {
            if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
                continue;
            }
            if ( Descriptor::containsPrivateKey( $input[ $key ] ) ) {
                $problems[] = $key . '_private_key'; // never stored: the previous value stays
            } else {
                $value[ $key ] = self::cleanShortText( $input[ $key ], $maxChars );
            }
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

    /** The text of the donation button, as typed in the settings or given to the block or the shortcode: plain text, one line, capped. */
    public static function cleanButtonText( string $text ): string
    {
        return self::cleanShortText( $text, self::MAX_BUTTON_CHARS );
    }

    private static function cleanShortText( string $text, int $maxChars ): string
    {
        $text = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_strip_all_tags( $text ) ) );
        return preg_match( '/^.{0,' . $maxChars . '}/us', $text, $m ) === 1 ? $m[0] : '';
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
