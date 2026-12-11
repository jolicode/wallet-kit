<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer;

/**
 * @internal
 */
final class GoogleEnumValue
{
    /**
     * Maps a Google enum value to a backed enum case, accepting the deprecated
     * camelCase aliases Google may still answer with ("signUp" => SIGN_UP).
     * A value this version does not know is kept as the raw string, so a
     * resource read from Google can be written back unchanged; a non-string gives null.
     *
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T|string|null
     */
    public static function from(string $enum, mixed $value): \BackedEnum|string|null
    {
        if (!\is_string($value)) {
            return null;
        }

        return $enum::tryFrom($value) ?? $enum::tryFrom(strtoupper((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', $value))) ?? $value;
    }

    /**
     * The JSON value of an enum property: the case value, or the raw string kept
     * for a value this version does not know.
     *
     * @template T of \BackedEnum
     *
     * @param T|string $value
     *
     * @return value-of<T>
     */
    public static function value(\BackedEnum|string $value): string|int
    {
        /** @var value-of<T> $raw */
        $raw = $value instanceof \BackedEnum ? $value->value : $value;

        return $raw;
    }
}
