<?php
declare( strict_types = 1 );

use BitcoinDonations\Config;
use BitcoinDonations\Donations;
use BitcoinDonations\Result;
use BitcoinDonations\Setup;

/**
 * Why: a fixed address must never move on and must never ask the payment-check service (that is the whole point of
 * the mode, and it needs no GMP); Lightning-only must show nothing before a Lightning entry is confirmed and must
 * never contact the service or the storage either. A regression would silently start rotating a fixed address or
 * leak the install to the explorer. Both modes use the same confirmation mechanism as the rotating one.
 */
final class StaticModesTest extends TestCase
{
    private const ADDRESS = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';
    private const OFFER = 'lno1qgsyxjtl6luzd9t3pr62xr7eemp6awnejusgf6gw45q75vcfqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq';

    /** @return array{0: Donations, 1: FixtureHttpClient, 2: FakeClock, 3: Config, 4: string} */
    private function make( array $values ): array
    {
        $dir = $this->tempDir();
        $config = new Config( $values + [ 'storage_dir' => $dir . '/storage' ], $dir );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        return [ new Donations( $config, $http, $clock ), $http, $clock, $config, $dir ];
    }

    public function testFixedAddressNeverMovesAndNeverAsksTheService(): void
    {
        [ $d, $http, $clock, $config, $dir ] = $this->make( [ 'address' => self::ADDRESS, 'confirmed_addresses' => [ self::ADDRESS ] ] );
        $http->funded[ self::ADDRESS ] = [ 5, 2 ]; // paid many times: a rotating address would move on
        for ( $i = 0; $i < 3; $i++ ) {
            $clock->advance( 3600 );
            $result = $d->current();
            $this->assertSame( self::ADDRESS, $result->address );
            $this->assertTrue( $result->toArray()['fixed'] );
        }
        $this->assertSame( null, $d->state() );
        Setup::inspect( $config, $http, $clock );
        $this->assertSame( [], $http->calls, 'no request to the payment-check service' );
        $this->assertTrue( ! is_dir( $dir . '/storage' ), 'no state storage is created' );
    }

    public function testFixedAddressIsConfirmedLikeTheFirstAddressesAndNothingShowsBefore(): void
    {
        [ $d, , , $config ] = $this->make( [ 'address' => self::ADDRESS ] );
        $this->assertSame( Result::UNCONFIRMED, $d->current()->status );
        $this->assertSame( [ self::ADDRESS ], $config->confirmationAddresses() );
        $this->assertSame( 'mismatch', $config->confirmTyped( [ 'onchain' => 'xxxxxx' ] )['status'] );
        $done = $config->confirmTyped( [ 'onchain' => substr( self::ADDRESS, -6 ) ] );
        $this->assertSame( 'confirmed', $done['status'] );
        $this->assertSame( [ self::ADDRESS ], $done['entries'] );
    }

    public function testOnlyOneOnChainInputIsAllowedAlongsideTheFixedAddress(): void
    {
        $this->assertRejected( fn () => ( new Config( [ 'address' => self::ADDRESS, 'addresses' => [ self::ADDRESS ] ], $this->tempDir() ) )->source() );
        $this->assertRejected( fn () => ( new Config( [ 'address' => [ self::ADDRESS ] ], $this->tempDir() ) )->source() );
    }

    public function testLightningOnlyShowsAtOnceWithoutConfirmationAndNeverAsksAnyone(): void
    {
        [ $d, $http, $clock, $config, $dir ] = $this->make( [ 'lightning_address' => 'Me@Example.com', 'bolt12_offer' => self::OFFER ] );
        $this->assertSame( [], $config->unconfirmedParts() );
        $array = $d->current()->toArray();
        $this->assertSame( [ 'v', 'status', 'lightning', 'lnurl', 'offer' ], array_keys( $array ), 'both entries, no on-chain fields, no confirmation needed' );
        $clock->advance( 100000 );
        Setup::inspect( $config, $http, $clock );
        $this->assertSame( null, $d->state() );
        $this->assertSame( [], $http->calls );
        $this->assertTrue( ! is_dir( $dir . '/storage' ) );
    }

    public function testLightningOnlyRefusesAnInvalidEntryInsteadOfShowingNothingSilently(): void
    {
        $this->assertRejected( fn () => ( new Config( [ 'lightning_address' => 'not an address' ], $this->tempDir() ) )->description(), 'not an address' );
        $this->assertRejected( fn () => ( new Config( [], $this->tempDir() ) )->description() );
        $this->assertRejected( fn () => ( new Config( [ 'lightning_address' => 'not an address' ], $this->tempDir() ) )->confirmationAddresses() );
    }
}
