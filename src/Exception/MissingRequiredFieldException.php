<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

/**
 * Thrown by a builder when a field the target platform requires was neither provided nor derivable.
 */
final class MissingRequiredFieldException extends \LogicException implements WalletKitException
{
    public static function forPlatform(string $platform, string $payload, string $field, string $hint): self
    {
        return new self(\sprintf('%s requires "%s" on %s. %s', $platform, $field, $payload, $hint));
    }
}
