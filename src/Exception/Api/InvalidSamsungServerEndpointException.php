<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown when a Samsung Server API endpoint cannot be built: an invalid "cc2"
 * country code, or a rejected "callback" URL (InvalidSamsungCallbackUrlException).
 */
class InvalidSamsungServerEndpointException extends \InvalidArgumentException implements WalletKitException
{
}
