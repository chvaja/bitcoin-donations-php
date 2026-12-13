<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

/** Supported networks. testnet4 and signet share address formats and differ only in the service endpoint. */
final class Network
{
    public const MAINNET = 'mainnet';
    public const TESTNET4 = 'testnet4';
    public const SIGNET = 'signet';

    private function __construct( public readonly string $name )
    {
    }

    public static function fromName( string $name ): self
    {
        if ( ! in_array( $name, [ self::MAINNET, self::TESTNET4, self::SIGNET ], true ) ) {
            throw new ConfigException( 'network must be one of: mainnet, testnet4, signet' );
        }
        return new self( $name );
    }

    /** 'mainnet' or 'test' (the address-format family). */
    public function family(): string
    {
        return $this->name === self::MAINNET ? 'mainnet' : 'test';
    }

    public function isMainnet(): bool
    {
        return $this->name === self::MAINNET;
    }

    public function hrp(): string
    {
        return $this->isMainnet() ? 'bc' : 'tb';
    }

    public function p2pkhVersion(): int
    {
        return $this->isMainnet() ? 0x00 : 0x6f;
    }

    public function p2shVersion(): int
    {
        return $this->isMainnet() ? 0x05 : 0xc4;
    }

    public function defaultEsploraUrl(): string
    {
        return match ( $this->name ) {
            self::MAINNET => 'https://mempool.space/api',
            self::SIGNET => 'https://mempool.space/signet/api',
            default => 'https://mempool.space/testnet4/api',
        };
    }
}
