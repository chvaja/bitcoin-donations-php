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
        public readonly ?string $qr = null,
        public readonly ?string $lightning = null,
        public readonly ?string $lnurl = null,
        public readonly ?string $offer = null,
        public readonly ?string $unifiedUri = null,
        public readonly ?string $unifiedQr = null,
        public readonly bool $fixed = false,
        public readonly ?string $description = null
    ) {
    }

    /**
     * @param string|null $address the on-chain address; null in Lightning-only mode
     * @param string|null $lightningAddress shown as text; its LNURL (LUD-16) is added for the QR code
     * @param string|null $offer a BOLT12 offer; with an on-chain address the unified URI and QR payload are added for API users
     * @param bool $fixed the single fixed address mode: the address never changes
     * @param string|null $description the owner's payment description, shown as one quiet line under the dialog title
     */
    public static function ok( ?string $address, string $label, ?string $lightningAddress = null, ?string $offer = null, bool $fixed = false, ?string $description = null ): self
    {
        $unified = $address !== null && $offer !== null;
        return new self(
            self::OK,
            $address,
            $address === null ? null : Bip21::uri( $address, $label ),
            $address === null ? null : Bip21::qrPayload( $address, $label ),
            $lightningAddress,
            $lightningAddress === null ? null : Lightning::lnurl( $lightningAddress ),
            $offer,
            $unified ? Bip21::unifiedUri( $address, $offer ) : null,
            $unified ? Bip21::unifiedQrPayload( $address, $offer ) : null,
            $fixed,
            $description
        );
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
            // Optional fields, present only when they apply. uri and qr always stay the plain on-chain request.
            $fields = [ 'address' => $this->address, 'uri' => $this->uri, 'qr' => $this->qr, 'lightning' => $this->lightning,
                'lnurl' => $this->lnurl, 'offer' => $this->offer, 'unified_uri' => $this->unifiedUri, 'unified_qr' => $this->unifiedQr,
                'fixed' => $this->fixed ? true : null, 'description' => $this->description ];
            foreach ( $fields as $key => $value ) {
                if ( $value !== null ) {
                    $out[ $key ] = $value;
                }
            }
        }
        return $out;
    }

    public function toJson(): string
    {
        return json_encode( $this->toArray(), JSON_UNESCAPED_SLASHES );
    }
}
