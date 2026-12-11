<?php

declare(strict_types=1);

/*
 * Parsing of Apple's DocC JSON (developer.apple.com/tutorials/data/documentation/walletpasses/*.json),
 * kept apart from the network so tests can feed it inline fixtures.
 */

/**
 * Property names of a DocC page, which ones are deprecated, and what Apple
 * publishes about each: whether it is required, its JSON type category (see
 * appleTypeCategory()) and its allowed values.
 *
 * @param array<string, mixed> $doc decoded DocC JSON
 *
 * @return array{
 *     names: list<string>,
 *     deprecated: list<string>,
 *     meta: array<string, array{required: bool|null, type: string|null, rawType: string, allowedValues: list<string>|null}>,
 * }
 */
function parseAppleDoccProperties(array $doc, string $source): array
{
    $names = null;
    $deprecated = [];
    $meta = [];
    foreach ($doc['primaryContentSections'] ?? [] as $section) {
        if ('properties' !== ($section['kind'] ?? null)) {
            continue;
        }
        $names ??= [];
        foreach ($section['items'] ?? [] as $item) {
            if (!\is_string($item['name'] ?? null)) {
                continue;
            }
            $name = $item['name'];
            $names[] = $name;
            if (true === ($item['deprecated'] ?? false)) {
                $deprecated[] = $name;
            }

            $rawType = implode('', array_map(
                static fn (mixed $t): string => \is_array($t) && \is_string($t['text'] ?? null) ? $t['text'] : '',
                \is_array($item['type'] ?? null) ? $item['type'] : [],
            ));

            $allowedValues = null;
            foreach (\is_array($item['attributes'] ?? null) ? $item['attributes'] : [] as $attribute) {
                if ('allowedValues' === ($attribute['kind'] ?? null) && \is_array($attribute['values'] ?? null)) {
                    $allowedValues = [...($allowedValues ?? []), ...array_values(array_filter($attribute['values'], 'is_string'))];
                }
            }
            if (null !== $allowedValues) {
                $allowedValues = array_values(array_unique($allowedValues));
                sort($allowedValues);
            }

            $meta[$name] = [
                'required' => \is_bool($item['required'] ?? null) ? $item['required'] : null,
                'type' => appleTypeCategory($rawType),
                'rawType' => $rawType,
                'allowedValues' => $allowedValues,
            ];
        }
    }

    if (null === $names || [] === $names) {
        throw new RuntimeException("No properties section in {$source} (DocC layout changed?).");
    }

    return ['names' => $names, 'deprecated' => $deprecated, 'meta' => $meta];
}

/**
 * Coarse JSON category of a DocC type label: `string`, `number`, `bool`,
 * `array` (`[Pass.Barcodes]`), `object` (`Pass.NFC`, `SemanticTags`), or null
 * when the label mixes types or is free-form (`any JSON data`).
 */
function appleTypeCategory(string $rawType): ?string
{
    $type = trim($rawType);

    return match (true) {
        '' === $type, str_contains($type, ', or '), str_contains($type, ' or '), 'any JSON data' === $type => null,
        (bool) preg_match('/^\[.+\]$/', $type) => 'array',
        'boolean' === $type => 'bool',
        \in_array($type, ['number', 'double', 'float', 'integer'], true), (bool) preg_match('/\binteger$/', $type) => 'number',
        (bool) preg_match('/\bstring$/i', $type) => 'string',
        (bool) preg_match('/^[A-Z]\w*(\.[A-Z]\w*)*$/', $type) => 'object',
        default => null,
    };
}
