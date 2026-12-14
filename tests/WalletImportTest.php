<?php
declare( strict_types = 1 );

use BitcoinDonations\Config;

/**
 * Why: owners paste backup files from wallets; a wrongly parsed file silently shows addresses the wallet does not
 * own. Expected addresses come from the independent fixture (tests/fixtures/wallet-files/expected.json).
 * Rejections: forged first address, encrypted BSMS, change-only input, non-segwit multisig (spec: reject, show nothing).
 */
final class WalletImportTest extends TestCase
{
    /** @return array<string, string> */
    private function addressesOf( array $values ): array
    {
        $dir = $this->tempDir();
        $source = ( new Config( $values + [ 'storage_dir' => $dir . '/storage' ], $dir ) )->source();
        $out = [];
        foreach ( [ 0, 1, 2, 9, 999, 1000 ] as $i ) {
            $out[ (string) $i ] = $source->addressAt( $i );
        }
        return $out;
    }

    private function expected( string $key ): array
    {
        $all = json_decode( $this->fixture( 'wallet-files/expected.json' ), true )[ $key ];
        return array_intersect_key( $all, array_flip( [ '0', '1', '2', '9', '999', '1000' ] ) );
    }

    public function testBsmsFilesDeriveTheWalletAddresses(): void
    {
        $this->requireGmp();
        foreach ( [ 'bsms-ok.bsms', 'bsms-no-restrictions.bsms' ] as $file ) {
            $this->assertSame( $this->expected( 'bsms' ), $this->addressesOf( [ 'descriptor' => $this->fixture( "wallet-files/$file" ) ] ), $file );
        }
    }

    public function testBsmsWithForgedFirstAddressEncryptedOrChangeOnlyIsRejected(): void
    {
        $this->requireGmp();
        foreach ( [ 'bsms-wrong-address.bsms', 'bsms-encrypted.txt', 'bsms-change-only.bsms' ] as $file ) {
            $this->assertRejected( fn () => $this->addressesOf( [ 'descriptor' => $this->fixture( "wallet-files/$file" ) ] ), $file );
        }
    }

    /** @return array<string, string> Core's addresses of the case whose descriptor starts with $prefix */
    private function coreAddressesOf( string $prefix ): array
    {
        foreach ( json_decode( $this->fixture( 'core/addresses.json' ), true )['cases'] as $case ) {
            if ( str_starts_with( $case['descriptor'], $prefix ) ) {
                return array_intersect_key( $case['addresses'], array_flip( [ '0', '1', '2', '9', '999', '1000' ] ) );
            }
        }
        throw new RuntimeException( "no Core case for $prefix" );
    }

    /**
     * Why: Nunchuk exports BSMS with account-level keys ending in a bare /* although the wallet uses the receive
     * branch /0/* (seen in two real exports). Expected addresses are Bitcoin Core's for the /0/* descriptor
     * (tests/fixtures/core, selected by descriptor); keys are public test keys. The line 2 checksums of the Nunchuk
     * fixtures were confirmed with Core getdescriptorinfo; the line 4 address of bsms-nunchuk-wrong-address.bsms is
     * Core's address of the same key with a literal /* (what the pre-fix code derived).
     */
    public function testBsmsWithoutReceiveBranchDerivesTheReceiveBranch(): void
    {
        $this->requireGmp();
        $wpkh = $this->coreAddressesOf( "wpkh([deadbeef/84'/0'/1']" );
        $multisig = $this->coreAddressesOf( "wsh(sortedmulti(1,[deadbeef/48'/0'/0'/2']" );
        $this->assertSame( $wpkh, $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/bsms-nunchuk-wpkh.bsms' ) ] ), 'single-sig' );
        $this->assertSame( $multisig, $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/bsms-nunchuk-multisig.bsms' ) ] ), '1-of-2 multisig' );
    }

    public function testBsmsWithoutReceiveBranchStillMustMatchItsFirstAddress(): void
    {
        $this->requireGmp();
        $this->assertRejected( fn () => $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/bsms-nunchuk-wrong-address.bsms' ) ] ) );
    }

    public function testColdcardAndSparrowMultisigFiles(): void
    {
        $this->requireGmp();
        $this->assertSame( $this->expected( 'bsms' ), $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/coldcard-p2wsh.txt' ) ] ) );
        $this->assertSame( $this->expected( 'sh-wsh' ), $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/coldcard-p2sh-p2wsh-per-key.txt' ) ] ) );
        $this->assertRejected( fn () => $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/coldcard-p2sh-unsupported.txt' ) ] ) );
    }

    public function testDescriptorExportsPickTheReceiveBranch(): void
    {
        $this->requireGmp();
        $this->assertSame( $this->expected( 'wpkh' ), $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/sparrow-two-lines.txt' ) ] ), 'two-line export' );
        $this->assertSame( $this->expected( 'wpkh' ), $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/listdescriptors.json' ) ] ), 'listdescriptors' );
        $this->assertRejected( fn () => $this->addressesOf( [ 'descriptor' => $this->fixture( 'wallet-files/listdescriptors-internal-only.json' ) ] ) );
    }

    public function testWalletFileOptionReadsAFile(): void
    {
        $this->requireGmp();
        $path = __DIR__ . '/fixtures/wallet-files/bsms-ok.bsms';
        $this->assertSame( $this->expected( 'bsms' ), $this->addressesOf( [ 'wallet_file' => $path ] ) );
    }
}
