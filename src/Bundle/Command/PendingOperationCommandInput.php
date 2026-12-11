<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Command;

use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

/**
 * Option parsing shared by the pending-operation commands.
 *
 * @internal
 */
final class PendingOperationCommandInput
{
    public static function platform(mixed $value): ?WalletPlatformEnum
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $platform = WalletPlatformEnum::tryFrom((string) $value);

        if (null === $platform) {
            throw new \InvalidArgumentException(\sprintf('The --platform option must be one of "%s", "%s" given.', implode('", "', array_map(static fn (WalletPlatformEnum $case): string => $case->value, WalletPlatformEnum::cases())), (string) $value));
        }

        return $platform;
    }

    public static function batchGroup(mixed $value): ?string
    {
        return null === $value || '' === $value ? null : (string) $value;
    }

    /**
     * @return list<int>|null null when no --id was given
     */
    public static function ids(mixed $values): ?array
    {
        if (!\is_array($values) || [] === $values) {
            return null;
        }

        return array_values(array_map(static fn (mixed $value): int => self::positiveInt($value, 'id'), $values));
    }

    public static function positiveInt(mixed $value, string $option): int
    {
        if (!ctype_digit((string) $value) || 0 === (int) $value) {
            throw new \InvalidArgumentException(\sprintf('The --%s option must be a positive integer.', $option));
        }

        return (int) $value;
    }
}
