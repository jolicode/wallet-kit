<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

/**
 * @internal
 */
final class GoogleEnumValue
{
    /**
     * Maps a Google enum value to a backed enum case, accepting the deprecated
     * camelCase aliases Google may still answer with ("signUp" => SIGN_UP).
     * Values this version does not know give null.
     *
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T|null
     */
    public static function from(string $enum, mixed $value): ?\BackedEnum
    {
        if (!\is_string($value)) {
            return null;
        }

        return $enum::tryFrom($value) ?? $enum::tryFrom(strtoupper((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', $value)));
    }
}
