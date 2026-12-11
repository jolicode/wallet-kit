<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

/**
 * Thrown when a Pass Designer template has no field with the given key.
 */
final class UnknownTemplateFieldException extends \InvalidArgumentException implements WalletKitException
{
    /**
     * @param list<string> $knownKeys
     */
    public static function forKey(string $key, array $knownKeys): self
    {
        return new self(\sprintf('The template has no field "%s". Known field keys: %s.', $key, [] === $knownKeys ? 'none' : implode(', ', $knownKeys)));
    }
}
