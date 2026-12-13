<?php
declare( strict_types = 1 );

require_once __DIR__ . '/wordpress-plugin.php';

/** In-memory stand-in for the WordPress options table, with the same add/update semantics. */
final class MemoryOptions implements BitcoinDonationsWp\Options
{
    /** @var array<string, mixed> */
    public array $values = [];

    public function get( string $name ): mixed
    {
        return $this->values[ $name ] ?? null;
    }

    public function add( string $name, mixed $value ): bool
    {
        if ( array_key_exists( $name, $this->values ) ) {
            return false;
        }
        $this->values[ $name ] = $value;
        return true;
    }

    public function update( string $name, mixed $value ): bool
    {
        $this->values[ $name ] = $value;
        return true;
    }

    public function delete( string $name ): bool
    {
        unset( $this->values[ $name ] );
        return true;
    }
}
