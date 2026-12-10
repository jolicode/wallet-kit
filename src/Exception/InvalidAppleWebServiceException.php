<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

/**
 * Thrown when the Apple Web Service URL / authentication token pair does not satisfy Apple's requirements.
 */
final class InvalidAppleWebServiceException extends \InvalidArgumentException implements WalletKitException
{
    public static function insecureUrl(string $url): self
    {
        return new self(\sprintf('Apple requires the Web Service URL to be served over HTTPS, got "%s".', $url));
    }

    public static function tokenTooShort(): self
    {
        return new self('Apple requires the Web Service authentication token to be at least 16 characters long.');
    }

    public static function incompletePair(): self
    {
        return new self('Apple requires webServiceURL and authenticationToken to be provided together. Set both on the context, or complete a context URL with withAppleAuthenticationToken().');
    }
}
