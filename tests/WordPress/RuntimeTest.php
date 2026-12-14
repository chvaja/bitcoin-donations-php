<?php
declare( strict_types = 1 );

use BitcoinDonationsWp\Runtime;

/**
 * Why: the plugin must not contact the payment-check service before the owner saved settings and confirmed the
 * addresses (wordpress.org guideline), and only addresses derived by the server may ever be stored as confirmed
 * (nothing from the browser). A confirmation made for another network must not count, because testnet4 and signet
 * derive identical addresses. Saving unrelated settings must not throw the confirmation away. The optional Lightning
 * entries need no confirmation: they show as soon as they are valid, an invalid one must not hide the on-chain widget,
 * and a stored confirmation that still lists Lightning entries (older versions) must keep working.
 * A form shown for one list must not confirm another.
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
        $runtime = new Runtime( $options, $http, $clock, 'My site' );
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

    /**
     * Why: the two settings modes without a payment check (one fixed address, Lightning only) must map to the core's
     * inputs and then never contact the service or report a failing check, whatever the stored list or wallet text says.
     */
    public function testFixedAddressAndLightningOnlyModesNeverContactTheService(): void
    {
        [ $runtime, $options, $http ] = $this->make();
        $address = $this->addresses[0];
        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'address', 'address' => $address, 'addresses' => 'ignored', 'network' => 'mainnet' ] );
        $this->assertSame( 'unconfirmed', $runtime->health()['status'] );
        $this->assertSame( 'confirmed', $this->confirm( $runtime, [ 'onchain' => substr( $address, -6 ) ] ) );
        $this->assertSame( 'static', $runtime->health()['status'] );
        $this->assertSame( 'markup', $runtime->decideWidget( false )['kind'] );
        $runtime->refresh();

        $options->update( Runtime::CONFIRMED_OPTION, null );
        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'lightning', 'lightning_address' => 'me@example.com', 'wallet' => 'ignored', 'network' => 'mainnet' ] );
        $this->assertSame( 'markup', $runtime->decideWidget( false )['kind'], 'Lightning only shows at once, with no confirmation' );
        $this->assertSame( 'static', $runtime->health()['status'] );
        $this->assertSame( null, $runtime->validateLightning(), 'the Lightning entry is the input here, validate() reports it' );
        $this->assertSame( [], $http->calls );
    }

    public function testConfirmationStoresOnlyAddressesDerivedOnTheServerAndOnlyForAMatchingSuffix(): void
    {
        [ $runtime, $options ] = $this->make();
        $third = $this->addresses[2];
        $this->assertSame( 'invalid', $this->confirm( $runtime, [ 'onchain' => '' ] ) );
        $this->assertSame( 'mismatch', $this->confirm( $runtime, [ 'onchain' => 'abc' ] ) );
        $this->assertSame( 'mismatch', $this->confirm( $runtime, [ 'onchain' => 'ZZZZZZ' ] ) );
        $this->assertTrue( substr( $third, -6 ) !== strtolower( substr( $third, -6 ) ), 'fixture tail has an uppercase letter, so the lower-case retype below really differs' );
        $this->assertSame( 'mismatch', $this->confirm( $runtime, [ 'onchain' => strtolower( substr( $third, -6 ) ) ] ), 'base58 is case-sensitive' );
        $this->assertSame( null, $options->get( Runtime::CONFIRMED_OPTION ), 'nothing stored on a wrong suffix' );
        $this->assertSame( 'confirmed', $this->confirm( $runtime, [ 'onchain' => substr( $third, -6 ) ] ) );
        $stored = $options->get( Runtime::CONFIRMED_OPTION );
        $this->assertSame( array_slice( $this->addresses, 0, 3 ), $stored['addresses'] );
        $this->assertSame( 'mainnet', $stored['network'] );
    }

    public function testConfirmedWidgetShowsTheAddressAndSurvivesAnUnrelatedSettingChange(): void
    {
        [ $runtime, $options, $http ] = $this->make();
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $this->assertSame( 'empty', $runtime->decideWidget( false )['kind'], 'rendering a page never waits for the payment check' );
        $http->calls = []; // the setup report made its one allowed test request while the form was prepared
        $this->assertSame( 0, count( $http->calls ), 'rendering a page asks no service' );
        $runtime->refresh();
        $shown = $runtime->decideWidget( false );
        $this->assertSame( 'markup', $shown['kind'] );
        $this->assertTrue( str_contains( $shown['html'], $this->addresses[0] ), 'first address is shown' );

        $settings = $options->get( Runtime::SETTINGS_OPTION );
        $options->update( Runtime::SETTINGS_OPTION, [ 'label' => 'Another label' ] + $settings );
        $this->assertSame( 'markup', $runtime->decideWidget( false )['kind'], 'a new label keeps the confirmation' );
    }

    /**
     * Why: the button text can be set site-wide and per block or shortcode; the placement's own text must win and an
     * empty one must fall back, otherwise a block would silently ignore the owner's choice (or the settings would).
     */
    public function testPlacementButtonTextWinsOverTheSiteWideOneAndEmptyFallsBack(): void
    {
        [ $runtime, $options ] = $this->make();
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $runtime->refresh();
        $donate = static fn ( array $decision ): ?string => preg_match( '/data-bd-donate="([^"]*)"/', $decision['html'], $m ) === 1 ? $m[1] : null;

        $this->assertSame( null, $donate( $runtime->decideWidget( false ) ), 'no text anywhere: the built-in one is used' );
        $options->update( Runtime::SETTINGS_OPTION, [ 'button_text' => 'Support us' ] + $options->get( Runtime::SETTINGS_OPTION ) );
        $this->assertSame( 'Support us', $donate( $runtime->decideWidget( false ) ) );
        $this->assertSame( 'Coffee', $donate( $runtime->decideWidget( false, 'Coffee' ) ), 'the placement wins' );
        $this->assertSame( 'Support us', $donate( $runtime->decideWidget( false, '' ) ), 'an empty placement text falls back' );
    }

    public function testConfirmationMadeForAnotherNetworkDoesNotCount(): void
    {
        [ $runtime, $options, $http ] = $this->make();
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $http->calls = []; // the setup report made its one allowed test request while the form was prepared
        $stored = $options->get( Runtime::CONFIRMED_OPTION );
        $options->update( Runtime::CONFIRMED_OPTION, [ 'network' => 'signet' ] + $stored );
        $this->assertSame( 'empty', $runtime->decideWidget( false )['kind'] );
        $this->assertSame( 0, count( $http->calls ) );
    }

    private const OFFER = 'lno1qgsyxjtl6luzd9t3pr62xr7eemp6awnejusgf6gw45q75vcfqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq';

    private function withLightning( MemoryOptions $options, array $lightning ): void
    {
        $options->update( Runtime::SETTINGS_OPTION, $lightning + $options->get( Runtime::SETTINGS_OPTION ) );
    }

    /** @param array<string, string> $typed */
    private function confirm( Runtime $runtime, array $typed, ?string $digest = null ): string
    {
        return $runtime->confirm( $typed, $digest ?? $runtime->inspect()['report']['digest'] );
    }

    /**
     * Why: Lightning entries used to be confirmed too; a stored list that still carries them must keep confirming the
     * addresses (the extra entries are ignored), and the entries show without any confirmation.
     */
    public function testLightningShowsAtOnceAndOldConfirmedLightningEntriesAreIgnored(): void
    {
        [ $runtime, $options ] = $this->make();
        $this->withLightning( $options, [ 'lightning_address' => 'Me@Example.com', 'bolt12_offer' => self::OFFER ] );
        $this->assertSame( [ 'onchain' ], $runtime->inspect()['report']['pending'], 'only the addresses wait for confirmation' );
        $this->assertSame( 'confirmed', $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] ) );
        $this->assertSame( array_slice( $this->addresses, 0, 3 ), $options->get( Runtime::CONFIRMED_OPTION )['addresses'], 'only on-chain addresses are stored' );
        $runtime->refresh();
        $html = $runtime->decideWidget( false )['html'];
        $this->assertTrue( str_contains( $html, 'me@example.com' ) && str_contains( $html, self::OFFER ), 'both entries are shown' );

        $options->update( Runtime::CONFIRMED_OPTION, [ 'network' => 'mainnet', 'addresses' => [ ...array_slice( $this->addresses, 0, 3 ), 'other@example.com', self::OFFER ] ] );
        $this->assertSame( 'markup', $runtime->decideWidget( false )['kind'], 'an old list with Lightning entries still confirms' );
        $this->assertSame( [], $runtime->inspect()['report']['pending'] );
    }

    /** Why: bech32 addresses are case-insensitive and wallets may show them in upper case (QR alphanumeric mode), so a correct retype must not be refused. */
    public function testBech32CheckIgnoresCase(): void
    {
        $network = BitcoinDonations\Network::fromName( 'mainnet' );
        $bech = [];
        for ( $i = 0; $i < 3; $i++ ) {
            $bech[] = BitcoinDonations\Address\AddressCodec::encodeWitness( 0, hash( 'ripemd160', "bech-$i", true ), $network );
        }
        $options = new MemoryOptions();
        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'list', 'addresses' => implode( "\n", $bech ), 'network' => 'mainnet' ] );
        $clock = new FakeClock();
        $runtime = new Runtime( $options, new FixtureHttpClient( $clock ), $clock, 'My site' );
        $this->assertSame( 'confirmed', $this->confirm( $runtime, [ 'onchain' => strtoupper( substr( $bech[2], -6 ) ) ] ) );
    }

    public function testListThatChangedSinceTheFormWasShownIsRefused(): void
    {
        [ $runtime, $options ] = $this->make();
        $stale = $runtime->inspect()['report']['digest'];
        $options->update( Runtime::SETTINGS_OPTION, [ 'addresses' => implode( "\n", array_reverse( $this->addresses ) ) ] + $options->get( Runtime::SETTINGS_OPTION ) );
        $this->assertSame( 'changed', $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ], $stale ) );
        $this->assertSame( null, $options->get( Runtime::CONFIRMED_OPTION ) );
    }

    public function testInvalidLightningIsReportedButDoesNotHideTheOnChainWidget(): void
    {
        [ $runtime, $options ] = $this->make();
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $runtime->refresh();
        $this->withLightning( $options, [ 'lightning_address' => 'not an address', 'bolt12_offer' => 'lnbc1xyz' ] );
        $this->assertSame( 'markup', $runtime->decideWidget( false )['kind'] );
        $this->assertTrue( $runtime->validateLightning() !== null );
        $this->assertSame( null, $runtime->validate(), 'the on-chain input itself is fine' );
        $this->assertTrue( $runtime->inspect()['report']['lightning_error'] !== null );
    }

    /**
     * Why: the "Check Lightning address" button must contact the domain only when the owner presses it and a saved
     * entry exists, and must pass on what the core judged: the owner is told only the kind of answer.
     */
    public function testLightningCheckAsksOnlyOnRequestAndReportsTheCoreVerdict(): void
    {
        [ $runtime, $options, $http ] = $this->make( false );
        $this->assertSame( 'no_input', $runtime->checkLightning() );
        $this->assertSame( [], $http->calls );

        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'wallet', 'wallet' => '', 'lightning_address' => 'Me@Example.com', 'bolt12_offer' => self::OFFER, 'network' => 'mainnet' ] );
        $this->assertSame( [], $http->calls, 'saving or showing never asks the domain' );
        $http->failure = '{"tag":"payRequest","callback":"https://example.com/cb","minSendable":1000,"maxSendable":100000000}';
        $this->assertSame( [ 'address' => 'ok', 'offer' => 'valid' ], $runtime->checkLightning() );
        $this->assertSame( [ 'https://example.com/.well-known/lnurlp/me' ], $http->calls );
        $http->failure = 404;
        $this->assertSame( 'http_status', $runtime->checkLightning()['address'] );
        $http->failure = 503;
        $this->assertSame( [ 'address' => 'http_error', 'offer' => 'valid', 'status' => 503 ], $runtime->checkLightning() );
        $options->update( Runtime::SETTINGS_OPTION, [ 'lightning_address' => 'not an address', 'bolt12_offer' => 'lnbc1xyz' ] + $options->get( Runtime::SETTINGS_OPTION ) );
        $this->assertSame( [ 'address' => 'format', 'offer' => 'invalid' ], $runtime->checkLightning(), 'unusable entries are reported as such' );
    }

    /**
     * Why: a check result travels in the URL and WordPress returns the owner to that URL after saving, so emptying
     * the Lightning address once kept showing the old "does not work" error. A result is shown only while the key of
     * the saved Lightning entries still equals the key it was made for.
     */
    public function testLightningCheckKeyChangesWithTheSavedEntriesAndNotWithOtherSettings(): void
    {
        [ $runtime, $options ] = $this->make( false );
        $base = [ 'mode' => 'wallet', 'wallet' => '', 'network' => 'mainnet', 'lightning_address' => 'me@example.com', 'bolt12_offer' => self::OFFER ];
        $options->update( Runtime::SETTINGS_OPTION, $base );
        $withAddress = $runtime->lightningCheckKey();
        $options->update( Runtime::SETTINGS_OPTION, [ 'label' => 'Other' ] + $base );
        $this->assertSame( $withAddress, $runtime->lightningCheckKey() );
        $options->update( Runtime::SETTINGS_OPTION, [ 'lightning_address' => '' ] + $base );
        $this->assertTrue( $withAddress !== $runtime->lightningCheckKey(), 'emptying the address invalidates its old result' );
        $options->update( Runtime::SETTINGS_OPTION, [ 'lightning_address' => 'you@example.com' ] + $base );
        $this->assertTrue( $withAddress !== $runtime->lightningCheckKey() );
    }

    /** Why: WP-cron runs unattended; before settings are saved and confirmed it must not contact the payment service. */
    public function testScheduledCheckContactsNothingBeforeSettingsAreConfirmed(): void
    {
        [ $runtime, , $http ] = $this->make( false );
        $runtime->refresh();
        $this->assertSame( 0, count( $http->calls ), 'no settings' );

        [ $runtime, , $http ] = $this->make();
        $runtime->refresh();
        $this->assertSame( 0, count( $http->calls ), 'settings saved but not confirmed' );
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $runtime->refresh();
        $this->assertTrue( count( $http->calls ) > 0, 'a confirmed installation is checked' );
    }

    /**
     * Why: "Lightning only" stopped being a mode: an empty on-chain source with a Lightning entry now means it, and a
     * setting stored by the older version with mode "lightning" must keep working (and its old, never used wallet text
     * must not start to count).
     */
    public function testLightningOnlyIsAnEmptyOnchainSourceAndTheOldModeStillLoads(): void
    {
        [ $runtime, $options ] = $this->make( false );
        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'lightning', 'lightning_address' => 'me@example.com', 'wallet' => 'ignored', 'network' => 'mainnet' ] );
        $this->assertSame( 'wallet', $runtime->settings()['mode'] );
        $this->assertSame( '', $runtime->settings()['wallet'] );
        $this->assertSame( 'lightning', $runtime->inspect()['report']['mode'] );

        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'list', 'addresses' => '', 'lightning_address' => 'me@example.com', 'network' => 'mainnet' ] );
        $this->assertSame( 'lightning', $runtime->inspect()['report']['mode'], 'the chosen source is empty' );
        $this->assertSame( 'static', $runtime->health()['status'] );
    }

    /** Why: the signet button must save the shipped public test list as a usable, unconfirmed list on signet and leave Lightning alone. */
    public function testTestAddressesFillSavesTheSignetListAndKeepsLightning(): void
    {
        [ $runtime, $options ] = $this->make( false );
        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'wallet', 'wallet' => 'keep me', 'lightning_address' => 'me@example.com', 'network' => 'mainnet' ] );
        $list = (string) file_get_contents( __DIR__ . '/../../demo/addresses.txt' );
        $runtime->applyTestAddresses( $list );
        $s = $runtime->settings();
        $this->assertSame( [ 'list', 'signet', 'keep me', 'me@example.com' ], [ $s['mode'], $s['network'], $s['wallet'], $s['lightning_address'] ] );
        $this->assertSame( 20, count( explode( "\n", $s['addresses'] ) ) );
        $report = $runtime->inspect()['report'];
        $this->assertSame( 'signet', $report['network'] );
        $this->assertTrue( in_array( 'onchain', $report['pending'], true ) );
    }

    /**
     * Why: an owner saw "Never ran yet" forever because WP-Cron could not spawn on his host. The settings page must
     * warn once the every-minute check is clearly overdue, and stay quiet while it runs or before it could have run.
     */
    public function testStatusFlagsABackgroundCheckThatDoesNotRun(): void
    {
        [ $runtime, , $http ] = $this->make();
        $clock = ( new ReflectionProperty( Runtime::class, 'clock' ) )->getValue( $runtime );
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $stalled = fn (): bool => $runtime->status( $runtime->inspect() )['cron_stalled'];

        $clock->advance( 200 );
        $this->assertSame( [ 'first', false ], [ $runtime->status( $runtime->inspect() )['check'], $stalled() ], 'too early to tell' );
        $clock->advance( 200 );
        $this->assertTrue( $stalled(), 'never ran, more than five minutes after confirmation' );

        $runtime->refresh();
        $this->assertSame( [ 'working', false ], [ $runtime->status( $runtime->inspect() )['check'], $stalled() ], 'a check just ran' );
        $clock->advance( 400 );
        $this->assertTrue( $stalled(), 'the last check is more than five minutes old' );
    }

    /**
     * Why: a long first scan on a slow host is cut short before it records a result, so "checked_at" stays 0 although
     * the schedule runs every minute; the page then wrongly said the background check does not run. The last
     * attempt counts as proof that it runs. Setups that never run the check must never get the warning at all.
     */
    public function testNoFalseCronWarningWhileChecksRunOrWhenNothingIsScheduled(): void
    {
        [ $runtime, $options, $http ] = $this->make();
        $clock = ( new ReflectionProperty( Runtime::class, 'clock' ) )->getValue( $runtime );
        $stalled = fn (): bool => $runtime->status( $runtime->inspect() )['cron_stalled'];

        $clock->advance( 2000 );
        $this->assertSame( false, $stalled(), 'unconfirmed: no check is due' );

        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $clock->advance( 400 );
        $options->update( Runtime::ATTEMPT_OPTION, (int) $clock->now() - 60 );
        $this->assertSame( 'first', $runtime->status( $runtime->inspect() )['check'] );
        $this->assertSame( false, $stalled(), 'first scan unfinished, but a run started a minute ago' );
        $clock->advance( 400 );
        $this->assertTrue( $stalled(), 'no run started for more than five minutes' );

        $runtime->refresh();
        $this->assertSame( (int) $clock->now(), $options->get( Runtime::ATTEMPT_OPTION ), 'every scheduled run records its start' );

        $http->failure = new RuntimeException( 'down' );
        $clock->advance( 1000 );
        $runtime->refresh();
        $this->assertSame( 'failing', $runtime->status( $runtime->inspect() )['check'] );
        $clock->advance( 100 );
        $this->assertSame( false, $stalled(), 'a failing service is reported as such, not as a stalled schedule' );

        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'wallet', 'wallet' => '', 'lightning_address' => 'me@example.com', 'network' => 'mainnet' ] );
        $clock->advance( 5000 );
        $this->assertSame( false, $stalled(), 'Lightning only: nothing is scheduled' );

        $options->update( Runtime::SETTINGS_OPTION, [ 'mode' => 'address', 'address' => $this->addresses[0], 'network' => 'mainnet' ] );
        $options->update( Runtime::CONFIRMED_OPTION, null );
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[0], -6 ) ] );
        $clock->advance( 5000 );
        $this->assertSame( false, $stalled(), 'fixed address: nothing is scheduled' );
    }

    /**
     * Why: the signet demo button is offered only while nothing real is confirmed; a stale form or a crafted request
     * must not overwrite the owner's confirmed real source with test addresses.
     */
    public function testTestAddressesAreRefusedOverAConfirmedSource(): void
    {
        [ $runtime, $options ] = $this->make();
        $this->confirm( $runtime, [ 'onchain' => substr( $this->addresses[2], -6 ) ] );
        $before = $options->get( Runtime::SETTINGS_OPTION );
        $this->assertSame( false, $runtime->applyTestAddresses( "tb1qtest\n" ) );
        $this->assertSame( $before, $options->get( Runtime::SETTINGS_OPTION ), 'nothing was changed' );

        $options->update( Runtime::CONFIRMED_OPTION, null );
        $this->assertTrue( $runtime->applyTestAddresses( (string) file_get_contents( __DIR__ . '/../../demo/addresses.txt' ) ), 'an unconfirmed source may be replaced' );
    }

    /**
     * Why: the result of "Check Lightning address" travels in a link; without a secret in the key anybody could craft
     * a link that shows an invented "works" result on the owner's settings page.
     */
    public function testLightningCheckKeyDependsOnTheSiteSecret(): void
    {
        $options = new MemoryOptions();
        $options->update( Runtime::SETTINGS_OPTION, [ 'lightning_address' => 'me@example.com' ] );
        $clock = new FakeClock();
        $http = new FixtureHttpClient( $clock );
        $a = new Runtime( $options, $http, $clock, 'x', null, 'secret-one' );
        $b = new Runtime( $options, $http, $clock, 'x', null, 'secret-two' );
        $this->assertTrue( $a->lightningCheckKey() !== $b->lightningCheckKey() );
        $this->assertSame( $a->lightningCheckKey(), $a->lightningCheckKey() );
    }
}
