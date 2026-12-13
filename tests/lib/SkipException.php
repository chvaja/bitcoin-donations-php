<?php
declare( strict_types = 1 );

final class SkipException extends RuntimeException
{
    public function __construct( string $message, public readonly bool $isGmp = false )
    {
        parent::__construct( $message );
    }
}
