<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Source;

use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Network;

final class DescriptorSource implements AddressSource
{
    /** @var array<int, string> */
    private array $cache = [];

    public function __construct( private readonly Descriptor $descriptor, private readonly Network $network )
    {
    }

    public function addressAt( int $index ): ?string
    {
        return $this->cache[ $index ] ??= $this->descriptor->addressAt( $index, $this->network );
    }

    public function count(): ?int
    {
        return null;
    }

    public function descriptor(): Descriptor
    {
        return $this->descriptor;
    }
}
