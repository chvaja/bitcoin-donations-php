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
