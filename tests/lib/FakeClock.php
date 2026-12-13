<?php
declare( strict_types = 1 );

final class FakeClock implements BitcoinDonations\Clock
{
    public function __construct( public float $now = 1_800_000_000.0 )
    {
    }

    public function now(): float
    {
        return $this->now;
    }

    public function advance( float $seconds ): void
    {
        $this->now += $seconds;
    }
}
