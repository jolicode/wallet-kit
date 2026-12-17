<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Internal;

/**
 * Deep copies builder state and builder output, so a built payload never shares a mutable object with the builder
 * (or with another payload). Enums, closures, immutable dates and objects that refuse serialization (such as a
 * template's temporary directory) are kept as they are.
 *
 * @internal
 */
final class DeepCopy
{
    /**
     * @template T
     *
     * @param T $value
     *
     * @return T
     */
    public static function of(mixed $value): mixed
    {
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::of($item);
            }

            return $value;
        }

        if (!\is_object($value) || $value instanceof \UnitEnum || $value instanceof \Closure || $value instanceof \DateTimeImmutable) {
            return $value;
        }

        try {
            return unserialize(serialize($value));
        } catch (\Throwable) {
            return $value;
        }
    }
}
