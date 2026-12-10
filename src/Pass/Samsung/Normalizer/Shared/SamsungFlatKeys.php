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

    /**
     * Prefixes each key ("value" => "barcode.value"); the "url" key becomes the bare prefix ("logoImage").
     *
     * @param mixed $values normalized nested value; anything but an array yields no keys
     *
     * @return array<string, mixed>
     */
    public static function prefix(string $prefix, mixed $values): array
    {
        if (!\is_array($values)) {
            return [];
        }

        $flat = [];
        foreach ($values as $key => $value) {
            $flat['url' === $key ? $prefix : $prefix . '.' . $key] = $value;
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
