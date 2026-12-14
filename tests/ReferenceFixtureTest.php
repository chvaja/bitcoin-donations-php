<?php
declare( strict_types = 1 );

use BitcoinDonations\Descriptor\Checksum;
use BitcoinDonations\Descriptor\Descriptor;
use BitcoinDonations\Network;

/**
 * Why: every supported descriptor shape must derive exactly the addresses a wallet derives (loss of money otherwise).
 * tests/fixtures/core/addresses.json holds addresses produced outside this code base (Bitcoin Core via
 * tools/generate-core-fixtures.sh; see the "generator" field for what produced the committed file).
 * Covers pkh, wpkh, sh-wpkh, tr, wsh and sh-wsh with multi and sortedmulti, with and without origin,
 * both h and ' hardened markers, single path and <0;1> multipath, mainnet and signet, indices 0-9, 999, 1000.
 * Edge cases: 3-of-4 multisig in several key orders (multi keeps the written order, sortedmulti ignores it),
 * keys with and without origin in one multisig, taproot and single-key scripts with origin and multipath.
 */
final class ReferenceFixtureTest extends TestCase
{
    public function testEveryFixtureDescriptorDerivesTheExpectedAddresses(): void
    {
        $this->requireGmp();
        $data = json_decode( $this->fixture( 'core/addresses.json' ), true );
        $this->assertTrue( count( $data['cases'] ) >= 50, 'fixture has the expected breadth' );
        foreach ( $data['cases'] as $case ) {
            $network = Network::fromName( $case['network'] );
            $this->assertSame( $case['checksum'], Checksum::compute( $case['descriptor'] ), 'checksum of ' . $case['descriptor'] );
            foreach ( [ $case['descriptor'], $case['descriptor'] . '#' . $case['checksum'] ] as $text ) {
                $descriptor = Descriptor::parse( $text );
                foreach ( $case['addresses'] as $index => $expected ) {
                    $this->assertSame( $expected, $descriptor->addressAt( (int) $index, $network ), substr( $case['descriptor'], 0, 30 ) . " #$index" );
                }
            }
        }
    }
}
