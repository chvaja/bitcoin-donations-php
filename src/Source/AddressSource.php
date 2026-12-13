<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Source;

/** Supplies receive addresses by index. */
interface AddressSource
{
    /** Address at the index, or null when a finite list is exhausted. */
    public function addressAt( int $index ): ?string;

    /** Number of addresses for finite sources, null when unbounded. */
    public function count(): ?int;
}
