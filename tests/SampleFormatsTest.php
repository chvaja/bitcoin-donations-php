<?php
declare( strict_types = 1 );

use BitcoinDonations\Config;

/**
 * Why: a wallet export read in the wrong way shows addresses the owner's wallet does not own (the Nunchuk bare /* export
 * case). Each sample in tests/fixtures/samples/manifest.json carries an expected address published by the wallet
 * project or a BIP (never produced by this code), or is expected to be rejected. The manifest names the source
 * and licence of every sample; samples of projects with an incompatible licence are not copied (see NOTICE.md).
 * Contract checked for all samples: the component returns the published address or refuses, never another address.
 */
final class SampleFormatsTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    private function samples(): array
    {
        return json_decode( $this->fixture( 'samples/manifest.json' ), true );
    }

    /** @return array<string, string> */
    private function addressesOf( array $sample ): array
    {
        $values = [ 'storage_dir' => $this->tempDir() . '/storage' ];
        if ( isset( $sample['network'] ) ) {
            $values['network'] = $sample['network'];
        }
        $input = $sample['input'];
        if ( isset( $input['xpub'] ) ) {
            $values['xpub'] = $input['xpub'];
            if ( isset( $input['script_type'] ) ) {
                $values['script_type'] = $input['script_type'];
            }
        } else {
            $values['descriptor'] = $input['text'] ?? $this->fixture( 'samples/' . $input['file'] );
        }
        $source = ( new Config( $values, $this->tempDir() ) )->source();
        $out = [];
        foreach ( $sample['addresses'] ?? [ '0' => '' ] as $index => $unused ) {
            $out[ (string) $index ] = $source->addressAt( (int) $index );
        }
        return $out;
    }

    public function testSamplesWithPublishedAddressesDeriveExactlyThem(): void
    {
        $this->requireGmp();
        $checked = 0;
        foreach ( $this->samples() as $sample ) {
            if ( isset( $sample['addresses'] ) ) {
                $this->assertSame( $sample['addresses'], $this->addressesOf( $sample ), $sample['id'] );
                $checked++;
            }
        }
        $this->assertTrue( $checked >= 20, 'manifest keeps its breadth' );
    }

    public function testSamplesOfUnsupportedOrBrokenFilesAreRejectedWithoutLeakingKeys(): void
    {
        $this->requireGmp();
        $checked = 0;
        foreach ( $this->samples() as $sample ) {
            if ( ( $sample['rejected'] ?? false ) !== true ) {
                continue;
            }
            $text = $sample['input']['text'] ?? $this->fixture( 'samples/' . $sample['input']['file'] );
            $key = preg_match( '/[xtyzuv]pub[1-9A-HJ-NP-Za-km-z]{100,}/i', $text, $m ) === 1 ? $m[0] : '';
            $this->assertRejected( fn () => $this->addressesOf( $sample ), $key );
            $checked++;
        }
        $this->assertTrue( $checked >= 20, 'manifest keeps its breadth' );
    }
}
