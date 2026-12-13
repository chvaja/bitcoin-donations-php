<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

/** What the component currently has to show. Never exposes an index or a donation count. */
final class Result
{
    public const OK = 'ok';
    public const PENDING = 'pending';
    public const UNCONFIRMED = 'unconfirmed';
    public const ERROR = 'error';

    private function __construct(
        public readonly string $status,
        public readonly ?string $address = null,
        public readonly ?string $uri = null,
        public readonly ?string $qr = null
    ) {
    }

    public static function ok( string $address, string $label ): self
    {
        return new self( self::OK, $address, Bip21::uri( $address, $label ), Bip21::qrPayload( $address, $label ) );
    }

    public static function without( string $status ): self
    {
        return new self( $status );
    }

    public function isOk(): bool
    {
        return $this->status === self::OK;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = [ 'v' => 1, 'status' => $this->status ];
        if ( $this->isOk() ) {
            $out['address'] = $this->address;
            $out['uri'] = $this->uri;
            $out['qr'] = $this->qr;
        }
        return $out;
    }

    public function toJson(): string
    {
        return json_encode( $this->toArray(), JSON_UNESCAPED_SLASHES );
    }
}
