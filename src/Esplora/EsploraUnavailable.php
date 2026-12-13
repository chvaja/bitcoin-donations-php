<?php
declare( strict_types = 1 );

namespace BitcoinDonations\Esplora;

/** The payment-check service could not give a usable answer. $kind is a short safe code. */
final class EsploraUnavailable extends \RuntimeException
{
    public function __construct( public readonly string $kind )
    {
        parent::__construct( $kind );
    }
}
