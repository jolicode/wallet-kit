<?php

declare(strict_types=1);

/*
 * Parsing of Samsung's card specification pages
 * (developer.samsung.com/wallet/DesignYourCard/CardSpecifications/*.html),
 * kept apart from the network so tests can feed it inline fixtures.
 *
 * Each attribute row starts with a cell holding the key and a
 * `<code>Type(len)</code>` annotation (the key itself is sometimes wrapped in
 * `<code>` too); the next cell starts with `(Required)`, `(Optional)` or
 * `(Conditional)`.
 */

/**
 * Keys from every attribute table of a page, the ones flagged
 * `<span class="deprecated">`, and what Samsung publishes about each key.
 *
 * @return array{
 *     keys: list<string>,
 *     deprecated: list<string>,
 *     meta: array<string, array{required: bool|null, type: string|null, rawType: string, maxLength: int|null, allowedValues: list<string>|null}>,
 * }
 */
function parseSamsungSpecHtml(string $html, string $source): array
{
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $doc->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) {
        throw new RuntimeException("Could not parse HTML from {$source}.");
    }

    $xpath = new DOMXPath($doc);
    $keys = [];
    $deprecated = [];
    $meta = [];
    $tables = 0;
    foreach ($xpath->query('//table') ?: [] as $table) {
        $headers = [];
        foreach ($xpath->query('.//th', $table) ?: [] as $th) {
            $headers[] = strtolower(trim($th->textContent));
        }
        // Attribute tables have a Description column; the card type/subtype table does not.
        if (!\in_array('description', $headers, true)) {
            continue;
        }
        ++$tables;

        foreach ($xpath->query('.//tr', $table) ?: [] as $tr) {
            // First cell of the row that carries a <code> type annotation (skips rowspan group cells).
            $cells = $xpath->query('./td[code]', $tr);
            $cell = false !== $cells ? $cells->item(0) : null;
            if (!$cell instanceof DOMElement || null === $cell->firstChild) {
                continue;
            }
            $name = trim($cell->firstChild->textContent);
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_.{}\[\]]*$/', $name)) {
                continue;
            }

            $keys[] = $name;
            $deprecatedMarkers = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " deprecated ")]', $cell);
            if (false !== $deprecatedMarkers && $deprecatedMarkers->length > 0) {
                $deprecated[] = $name;
            }

            // Everything in the cell after the key: `String(32)`, `Long(13)`, `Object Array(4096)`, `Array of Object`.
            $typeTexts = [];
            for ($node = $cell->firstChild->nextSibling; null !== $node; $node = $node->nextSibling) {
                $typeTexts[] = $node->textContent;
            }
            $rawType = trim(preg_replace('/\s+/', ' ', implode(' ', $typeTexts)) ?? '');
            $rawType = trim(preg_replace('/^\((?:Deprecated|New)\)\s*/i', '', $rawType) ?? $rawType);

            $description = '';
            for ($sibling = $cell->nextSibling; null !== $sibling; $sibling = $sibling->nextSibling) {
                if ($sibling instanceof DOMElement && 'td' === $sibling->nodeName) {
                    // Join text nodes with spaces: `<br>` and `<p>` separate sentences without whitespace.
                    $texts = [];
                    foreach ($xpath->query('.//text()', $sibling) ?: [] as $text) {
                        $texts[] = $text->textContent;
                    }
                    $description = trim(preg_replace('/\s+/', ' ', implode(' ', $texts)) ?? '');
                    break;
                }
            }

            $meta[$name] = [
                'required' => samsungRequirement($description),
                'type' => samsungTypeCategory($rawType),
                'rawType' => $rawType,
                'maxLength' => preg_match('/\((\d+)\)$/', $rawType, $lm) ? (int) $lm[1] : null,
                'allowedValues' => samsungAllowedValues($description),
            ];
        }
    }

    if (0 === $tables || [] === $keys) {
        throw new RuntimeException("No attribute table found in {$source} (page layout changed?).");
    }

    return ['keys' => $keys, 'deprecated' => $deprecated, 'meta' => $meta];
}

/**
 * true for `(Required)`, false for `(Optional)`, null for `(Conditional)` or no marker.
 */
function samsungRequirement(string $description): ?bool
{
    if (!preg_match('/^\(\s*(Required|Optional|Conditional)\s*\)/i', $description, $m)) {
        return null;
    }

    return match (strtolower($m[1])) {
        'required' => true,
        'optional' => false,
        default => null,
    };
}

/**
 * Coarse JSON category of a type annotation: `String(32)` → string, `Long(13)` /
 * `Integer` → number, `Boolean` → bool, anything mentioning `Array` (`Array of
 * Object`, `Object Array(4096)`) → array, `Object` → object.
 */
function samsungTypeCategory(string $rawType): ?string
{
    $type = strtolower(trim($rawType));
    if (preg_match('/\barray\b/', $type)) {
        return 'array';
    }

    return match (preg_replace('/\(.*$/', '', $type)) {
        'string' => 'string',
        'long', 'integer', 'int', 'number', 'double', 'float' => 'number',
        'boolean', 'bool' => 'bool',
        'object', 'json' => 'object',
        default => null,
    };
}

/**
 * Values listed as `Acceptable values: dark, light.` in a description, or null.
 *
 * @return list<string>|null
 */
function samsungAllowedValues(string $description): ?array
{
    if (!preg_match('/Acceptable values?\s*:\s*([A-Za-z0-9_\-]+(?:\s*(?:,|\bor\b)\s*[A-Za-z0-9_\-]+)*)/i', $description, $m)) {
        return null;
    }

    $values = preg_split('/\s*(?:,|\bor\b)\s*/i', trim($m[1])) ?: [];
    $values = array_values(array_unique(array_filter(array_map('trim', $values), static fn (string $v): bool => '' !== $v)));
    sort($values);

    return [] === $values ? null : $values;
}
