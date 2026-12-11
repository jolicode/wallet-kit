<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown by a pending-operation processor when an operation can never succeed
 * (retrying it would only burn attempts): the operation is failed at once.
 */
final class PermanentOperationFailureException extends \RuntimeException implements WalletKitException
{
}
