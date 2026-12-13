<?php
declare( strict_types = 1 );

final class TempDir
{
    public static function create(): string
    {
        $dir = sys_get_temp_dir() . '/bd-test-' . bin2hex( random_bytes( 6 ) );
        mkdir( $dir, 0700, true );
        return $dir;
    }

    public static function remove( string $dir ): void
    {
        if ( ! is_dir( $dir ) ) {
            return;
        }
        foreach ( array_diff( scandir( $dir ), [ '.', '..' ] ) as $name ) {
            $item = $dir . '/' . $name;
            is_dir( $item ) && ! is_link( $item ) ? self::remove( $item ) : unlink( $item );
        }
        rmdir( $dir );
    }
}
