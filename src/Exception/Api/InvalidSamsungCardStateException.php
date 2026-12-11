<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown when a card state cannot be sent in a Samsung Update Notification: a state
 * outside the documented ones (CANCELED, PENDING…), MIGRATED without its "atwLink"
 * and "oldRefId", or MIGRATED in a queued push (which cannot carry them).
 */
final class InvalidSamsungCardStateException extends \InvalidArgumentException implements WalletKitException
{
}
