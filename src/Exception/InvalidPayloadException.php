<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

/**
 * Thrown when a payload model is given a combination or size of values its platform rejects.
 */
final class InvalidPayloadException extends \InvalidArgumentException implements WalletKitException
{
}
