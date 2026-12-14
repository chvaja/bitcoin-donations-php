<?php
declare( strict_types = 1 );

abstract class TestCase
{
    /** @var callable[] */
    private array $cleanups = [];

    protected function assertSame( mixed $expected, mixed $actual, string $message = '' ): void
    {
        if ( $expected !== $actual ) {
            throw new RuntimeException( ( $message !== '' ? $message . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ' got ' . var_export( $actual, true ) );
        }
    }

    protected function assertTrue( bool $condition, string $message = 'assertion failed' ): void
    {
        if ( ! $condition ) {
            throw new RuntimeException( $message );
        }
    }

    /** Asserts the callable throws ConfigException and that the message never contains $secret. */
    protected function assertRejected( callable $fn, string $secret = '' ): string
    {
        try {
            $fn();
        } catch ( BitcoinDonations\ConfigException $e ) {
            if ( $secret !== '' && str_contains( $e->getMessage(), $secret ) ) {
                throw new RuntimeException( 'error message leaks key material' );
            }
            return $e->getMessage();
        }
        throw new RuntimeException( 'expected the input to be rejected' );
    }

    /** Stands in for "after the response was sent": runs the deferred payment check right away. */
    protected static function inline( callable $job ): void
    {
        $job();
    }

    protected function requireGmp(): void
    {
        if ( ! extension_loaded( 'gmp' ) ) {
            throw new SkipException( 'ext-gmp not available', true );
        }
    }

    protected function onCleanup( callable $fn ): void
    {
        $this->cleanups[] = $fn;
    }

    public function cleanup(): void
    {
        foreach ( $this->cleanups as $fn ) {
            $fn();
        }
        $this->cleanups = [];
    }

    protected function tempDir(): string
    {
        $dir = TempDir::create();
        $this->onCleanup( static fn () => TempDir::remove( $dir ) );
        return $dir;
    }

    protected function fixture( string $path ): string
    {
        return file_get_contents( __DIR__ . '/../fixtures/' . $path );
    }
}
