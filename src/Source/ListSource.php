<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Source;

use BitcoinDonations\Address\AddressCodec;
use BitcoinDonations\ConfigException;
use BitcoinDonations\Network;

/** A pre-generated address list. The whole list is validated up front; one error rejects it all. */
final class ListSource implements AddressSource
{
    /** @var string[] */
    private array $addresses = [];

    /** @param string[] $addresses */
    public function __construct( array $addresses, Network $network )
    {
        $seen = [];
        $position = 0;
        foreach ( $addresses as $address ) {
            $position++;
            $info = AddressCodec::decode( trim( (string) $address ) );
            if ( $info === null ) {
                throw new ConfigException( "address list entry $position is not a valid address" );
            }
            if ( $info['family'] !== $network->family() ) {
                throw new ConfigException( "address list entry $position belongs to a different network" );
            }
            $key = strtolower( $info['canonical'] );
            if ( isset( $seen[ $key ] ) ) {
                throw new ConfigException( "address list entry $position is a duplicate" );
            }
            $seen[ $key ] = true;
            $this->addresses[] = $info['canonical'];
        }
        if ( $this->addresses === [] ) {
            throw new ConfigException( 'address list is empty' );
        }
    }

    /** Splits text with one address per line (blank lines and # comments ignored). @return string[] */
    public static function parseLines( string $text ): array
    {
        $out = [];
        foreach ( preg_split( '/\R/', $text ) as $line ) {
            $line = trim( $line );
            if ( $line !== '' && $line[0] !== '#' ) {
                $out[] = $line;
            }
        }
        return $out;
    }

    public function addressAt( int $index ): ?string
    {
        return $this->addresses[ $index ] ?? null;
    }

    public function count(): ?int
    {
        return count( $this->addresses );
    }
}
