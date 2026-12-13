<?php
declare( strict_types = 1 );

use BitcoinDonationsWp\Runtime;

/**
 * Why: the plugin must not contact the payment-check service before the owner saved settings and confirmed the
 * addresses (wordpress.org guideline), and only addresses derived by the server may ever be stored as confirmed
 * (nothing from the browser). A confirmation made for another network must not count, because testnet4 and signet
 * derive identical addresses. Saving unrelated settings must not throw the confirmation away.
 */
final class RuntimeTest extends TestCase
{
    /** @var string[] */
    private array $addresses = [];

    /** @return array{0: Runtime, 1: MemoryOptions, 2: FixtureHttpClient} */
    private function make( bool $withSettings = true ): array
    {
        $this->addresses = TestAddresses::list();
        $options = new MemoryOptions();
        if ( $withSettings ) {
            $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'list', 'addresses' => implode( "\n", $this->addresses ), 'network' => 'mainnet' ] );
        }
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        $runtime = new Runtime( $options, $http, $clock, [ 'title' => 'T', 'copy' => 'C', 'copied' => 'D' ], 'My site' );
        return [ $runtime, $options, $http ];
    }

    public function testNothingIsContactedBeforeSettingsAreSavedAndConfirmed(): void
    {
        [ $runtime, , $http ] = $this->make( false );
        $this->assertSame( 'notice', $runtime->decideWidget( true )['kind'] );
        $this->assertSame( 'empty', $runtime->decideWidget( false )['kind'] );
        $this->assertSame( [ 'state' => 'unconfigured' ], $runtime->inspect() );
        $this->assertSame( 0, count( $http->calls ) );

        [ $runtime, , $http ] = $this->make();
        $this->assertSame( 'empty', $runtime->decideWidget( false )['kind'] );
        $this->assertSame( 'unconfirmed', $runtime->decideWidget( true )['reason'] );
        $this->assertSame( 'unconfirmed', $runtime->health()['status'] );
        $this->assertSame( 0, count( $http->calls ), 'unconfirmed settings never trigger a payment check' );
    }

    public function testConfirmationStoresOnlyAddressesDerivedOnTheServerAndOnlyForAMatchingSuffix(): void
    {
        [ $runtime, $options ] = $this->make();
        $third = $this->addresses[2];
        $this->assertSame( 'invalid', $runtime->confirm( 'abc' ) );
        $this->assertSame( 'mismatch', $runtime->confirm( 'ZZZZZZ' ) );
        $this->assertSame( null, $options->get( Runtime::CONFIRMED_OPTION ), 'nothing stored on a wrong suffix' );
        $this->assertSame( 'confirmed', $runtime->confirm( substr( $third, -6 ) ) );
        $stored = $options->get( Runtime::CONFIRMED_OPTION );
        $this->assertSame( array_slice( $this->addresses, 0, 3 ), $stored['addresses'] );
        $this->assertSame( 'mainnet', $stored['network'] );
    }

    public function testConfirmedWidgetShowsTheAddressAndSurvivesAnUnrelatedSettingChange(): void
    {
        [ $runtime, $options, $http ] = $this->make();
        $runtime->confirm( substr( $this->addresses[2], -6 ) );
        $shown = $runtime->decideWidget( false );
        $this->assertSame( 'markup', $shown['kind'] );
        $this->assertTrue( str_contains( $shown['html'], $this->addresses[0] ), 'first address is shown' );

        $settings = $options->get( Runtime::SETTINGS_OPTION );
        $options->update( Runtime::SETTINGS_OPTION, [ 'label' => 'Another label' ] + $settings );
        $this->assertSame( 'markup', $runtime->decideWidget( false )['kind'], 'a new label keeps the confirmation' );
    }

    public function testConfirmationMadeForAnotherNetworkDoesNotCount(): void
    {
        [ $runtime, $options, $http ] = $this->make();
        $runtime->confirm( substr( $this->addresses[2], -6 ) );
        $stored = $options->get( Runtime::CONFIRMED_OPTION );
        $options->update( Runtime::CONFIRMED_OPTION, [ 'network' => 'signet' ] + $stored );
        $this->assertSame( 'empty', $runtime->decideWidget( false )['kind'] );
        $this->assertSame( 0, count( $http->calls ) );
    }
}
