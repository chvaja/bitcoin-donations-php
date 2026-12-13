<?php
declare( strict_types = 1 );

namespace BitcoinDonations;

/**
 * Invalid or unsupported input/configuration. Messages describe the kind and
 * position of a problem and never contain key material.
 */
final class ConfigException extends \RuntimeException
{
}
