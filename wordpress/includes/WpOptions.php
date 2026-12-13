<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** Options in the WordPress options table, never autoloaded (they are only needed where the widget renders). */
final class WpOptions implements Options
{
    public function get( string $name ): mixed
    {
        return get_option( $name, null );
    }

    public function add( string $name, mixed $value ): bool
    {
        return add_option( $name, $value, '', false );
    }

    public function update( string $name, mixed $value ): bool
    {
        // update_option() returns false when nothing changed, which is not a failure for us.
        if ( get_option( $name, null ) === $value ) {
            return true;
        }
        return update_option( $name, $value, false );
    }

    public function delete( string $name ): bool
    {
        return delete_option( $name );
    }
}
