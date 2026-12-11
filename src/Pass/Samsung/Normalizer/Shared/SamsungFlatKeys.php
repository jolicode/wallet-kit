<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared;

use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * Samsung card attributes are flat: nested values use dotted keys ("barcode.value") and lists are JSON strings.
 */
final class SamsungFlatKeys
{
    public const int MAX_LOCATIONS = 10;

    public const int MAX_LOCATIONS_LENGTH = 1024;

    /** Details allowed on the start/end dates of most card types. */
    public const array DATE_DETAILS = ['zoneId', 'literalValue', 'address'];

    /** Details allowed on the start/end dates of generic cards. */
    public const array GENERIC_DATE_DETAILS = ['zoneId', 'literalValue', 'address', 'relativeNotiTime'];

    /** Details allowed on the reservation "arrival". */
    public const array ARRIVAL_DETAILS = ['time', 'zoneId', 'literalValue', 'address'];

    /**
     * Prefixes each key ("value" => "barcode.value"); the $bareKey key becomes the bare prefix
     * ("url" => "logoImage", "data" => "idPhoto").
     *
     * @param mixed $values normalized nested value; anything but an array yields no keys
     *
     * @return array<string, mixed>
     */
    public static function prefix(string $prefix, mixed $values, string $bareKey = 'url'): array
    {
        if (!\is_array($values)) {
            return [];
        }

        $flat = [];
        foreach ($values as $key => $value) {
            $flat[$bareKey === $key ? $prefix : $prefix . '.' . $key] = $value;
        }

        return $flat;
    }

    /**
     * Prefixes normalized date details ("zoneId" => "startDate.zoneId"), rejecting the
     * details the card type does not document.
     *
     * @param mixed        $values  normalized {@see \Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails}
     * @param list<string> $allowed detail names documented for this date key
     *
     * @return array<string, mixed>
     */
    public static function dateDetails(string $dateKey, mixed $values, array $allowed): array
    {
        if (\is_array($values)) {
            $unsupported = array_diff(array_keys($values), $allowed);

            if ([] !== $unsupported) {
                throw new InvalidPayloadException(\sprintf('Samsung Wallet does not support "%s" on this card type; allowed details: %s.', implode('", "', array_map(static fn (int|string $key): string => $dateKey . '.' . $key, $unsupported)), implode(', ', $allowed)));
            }
        }

        return self::prefix($dateKey, $values);
    }

    /**
     * Flattens a list of nested values as numbered groups ("relCoupon1.title", "document2.format").
     *
     * @param list<mixed> $normalized normalized items
     *
     * @return array<string, mixed>
     */
    public static function indexed(string $prefix, array $normalized, int $max, string $bareKey = 'url'): array
    {
        if (\count($normalized) > $max) {
            throw new InvalidPayloadException(\sprintf('Samsung Wallet accepts at most %d "%s{i}" entries, got %d.', $max, $prefix, \count($normalized)));
        }

        $flat = [];
        foreach ($normalized as $index => $values) {
            $flat += self::prefix($prefix . ($index + 1), $values, $bareKey);
        }

        return $flat;
    }

    /**
     * @param list<mixed> $locations normalized {@see \Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location} entries
     */
    public static function locations(array $locations): string
    {
        if (\count($locations) > self::MAX_LOCATIONS) {
            throw new InvalidPayloadException(\sprintf('Samsung Wallet accepts at most %d locations, got %d.', self::MAX_LOCATIONS, \count($locations)));
        }

        $json = json_encode($locations, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);
        if (mb_strlen($json) > self::MAX_LOCATIONS_LENGTH) {
            throw new InvalidPayloadException(\sprintf('Samsung Wallet "locations" must not exceed %d characters once JSON-encoded, got %d.', self::MAX_LOCATIONS_LENGTH, mb_strlen($json)));
        }

        return $json;
    }
}
