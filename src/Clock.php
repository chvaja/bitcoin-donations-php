<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

/** Time seam so tests never wait for real time. */
interface Clock
{
    /** Seconds since the epoch, with fractions. */
    public function now(): float;
}
