<?php
declare( strict_types = 1 );

/** Deterministic valid mainnet addresses, so tests need no wallet derivation (and no GMP). */
final class TestAddresses
{
    /** @return string[] */
    public static function list( int $count = 30 ): array
    {
        $out = [];
        for ( $i = 0; $i < $count; $i++ ) {
            $out[] = BitcoinDonations\Address\AddressCodec::encodeP2pkh( hash( 'ripemd160', "address-$i", true ), BitcoinDonations\Network::fromName( 'mainnet' ) );
        }
        return $out;
    }
}
