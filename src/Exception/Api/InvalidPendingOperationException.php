<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown when a bulk operation is invalid: by a throttled dispatcher before anything
 * is queued (missing key, unknown type, no server endpoint…), or by a processor for a
 * corrupt queued payload (the operation then fails permanently).
 */
final class InvalidPendingOperationException extends \InvalidArgumentException implements WalletKitException
{
}
