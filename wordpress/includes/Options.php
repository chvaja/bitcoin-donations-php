<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** Seam over the WordPress options API, so the logic around it runs without WordPress. No semantics of its own. */
interface Options
{
    /** @return mixed the stored value, or null when the option does not exist */
    public function get( string $name ): mixed;

    /** Creates the option; false when it already exists (or the database refuses). */
    public function add( string $name, mixed $value ): bool;

    /** Creates or replaces the option; true also when the value is already stored. */
    public function update( string $name, mixed $value ): bool;

    public function delete( string $name ): bool;
}
