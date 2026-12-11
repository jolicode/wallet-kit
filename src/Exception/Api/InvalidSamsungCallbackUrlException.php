<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

/**
 * Thrown when the "callback" URL received in Samsung Send Card State (an unsigned
 * body field) is not an absolute https URL on an allowed Samsung Server API host:
 * signed Samsung Server API calls are never sent to such a URL.
 */
final class InvalidSamsungCallbackUrlException extends InvalidSamsungServerEndpointException
{
}
