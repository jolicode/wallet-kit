<?php

declare(strict_types=1);

/*
 * Shared helpers for the tools/spec scripts: extract the top-level keys (and
 * their optional marker and type) of a `@phpstan-type Foo array{...}` shape
 * from a PHP model file, and classify phpstan types into coarse JSON types.
 */

/**
 * Locate `@phpstan-type {$typeName} array{` in $content and return the sorted,
 * unique top-level keys of that shape. $path descends into nested inline
 * shapes, e.g. ['card'] for `array{card: array{type: ..., data: ...}}`.
 *
 * @param list<string> $path
 *
 * @return list<string>
 */
function extractPhpStanShapeKeys(string $content, string $typeName, array $path = []): array
{
    return extractTopLevelShapeKeys(extractPhpStanShapeBody($content, $typeName, $path));
}

/**
 * Like extractPhpStanShapeKeys(), but keeps each key's optional marker (`key?:`)
 * and its declared type, sorted by key.
 *
 * @param list<string> $path
 *
 * @return array<string, array{optional: bool, type: string}>
 */
function extractPhpStanShapeEntries(string $content, string $typeName, array $path = []): array
{
    $entries = splitTopLevelShapeEntriesDetailed(extractPhpStanShapeBody($content, $typeName, $path));
    ksort($entries, \SORT_STRING);

    return $entries;
}

/**
 * Body (text between the outer braces) of `@phpstan-type {$typeName} array{...}`,
 * or of the nested inline shape $path points to.
 *
 * @param list<string> $path
 */
function extractPhpStanShapeBody(string $content, string $typeName, array $path = []): string
{
    $pattern = '/@phpstan-type\s+' . preg_quote($typeName, '/') . '\s+array\s*\{/';
    if (!preg_match($pattern, $content, $m, \PREG_OFFSET_CAPTURE)) {
        throw new RuntimeException("Could not find @phpstan-type {$typeName} array{ in file.");
    }

    $openBracePos = $m[0][1] + \strlen($m[0][0]) - 1;
    $body = extractBalancedBraceBody($content, $openBracePos);

    foreach ($path as $segment) {
        $entries = splitTopLevelShapeEntries($body);
        if (!\array_key_exists($segment, $entries)) {
            throw new RuntimeException("Shape {$typeName} has no key '{$segment}'.");
        }
        if (!preg_match('/^\s*array\s*\{/', $entries[$segment], $nm)) {
            throw new RuntimeException("Shape {$typeName}.{$segment} is not an inline array{} shape.");
        }
        $body = extractBalancedBraceBody($entries[$segment], \strlen($nm[0]) - 1);
    }

    return $body;
}

/**
 * Names of the `@phpstan-type Foo array{...}` aliases declared in $content, in
 * declaration order. Aliases of scalar or union types are skipped.
 *
 * @return list<string>
 */
function listPhpStanShapeAliases(string $content): array
{
    preg_match_all('/@phpstan-type\s+(\w+)\s+array\s*\{/', $content, $m);

    return array_values(array_unique($m[1]));
}

/**
 * Return the text between the `{` at $openBracePos and its matching `}`.
 */
function extractBalancedBraceBody(string $content, int $openBracePos): string
{
    $len = \strlen($content);
    if ($openBracePos >= $len || '{' !== $content[$openBracePos]) {
        throw new RuntimeException('Expected { at array shape start.');
    }

    $depth = 0;
    for ($i = $openBracePos; $i < $len; ++$i) {
        $c = $content[$i];
        if ('{' === $c) {
            ++$depth;
        } elseif ('}' === $c) {
            --$depth;
            if (0 === $depth) {
                return substr($content, $openBracePos + 1, $i - $openBracePos - 1);
            }
        }
    }

    throw new RuntimeException('Unclosed array shape braces.');
}

/**
 * Keys declared at depth 0 of an array shape body (the text between the outer
 * braces), sorted and unique.
 *
 * @return list<string>
 */
function extractTopLevelShapeKeys(string $body): array
{
    $keys = array_map('strval', array_keys(splitTopLevelShapeEntries($body)));
    sort($keys);

    return $keys;
}

/**
 * Split an array shape body into `key => value type` at depth 0. Handles
 * docblock ` * ` prefixes, `//` comments, multi-line and single-line shapes,
 * nested `array{}` / generics / callables, and bare or quoted keys
 * (`'barcode.value'?: string`). Entries without a key (list shapes) are skipped.
 *
 * @return array<string, string>
 */
function splitTopLevelShapeEntries(string $body): array
{
    return array_map(static fn (array $entry): string => $entry['type'], splitTopLevelShapeEntriesDetailed($body));
}

/**
 * splitTopLevelShapeEntries() plus the optional marker of each key.
 *
 * @return array<string, array{optional: bool, type: string}>
 */
function splitTopLevelShapeEntriesDetailed(string $body): array
{
    $lines = [];
    foreach (preg_split('/\R/', $body) ?: [] as $line) {
        $line = preg_replace('/^\s*\*(?!\/)\s?/', '', $line) ?? $line;
        $line = preg_replace('#^\s*//.*$#', '', $line) ?? $line;
        $lines[] = $line;
    }

    $entries = [];
    foreach (splitTopLevel(implode("\n", $lines), ',') as $entry) {
        $entry = trim($entry);
        if ('' === $entry) {
            continue;
        }
        if (!preg_match('/^(?:\'([^\']+)\'|"([^"]+)"|([a-zA-Z_][a-zA-Z0-9_]*))(\??)\s*:/', $entry, $km)) {
            continue;
        }
        $key = match (true) {
            '' !== $km[1] => $km[1],
            '' !== $km[2] => $km[2],
            default => $km[3],
        };
        $entries[$key] = ['optional' => '?' === $km[4], 'type' => trim(substr($entry, \strlen($km[0])))];
    }

    return $entries;
}

/**
 * Split $text on $separator where it is not nested in quotes, braces, brackets,
 * parentheses or generics.
 *
 * @return list<string>
 */
function splitTopLevel(string $text, string $separator): array
{
    $parts = [];
    $depth = 0;
    $current = '';
    $quote = null;
    $len = \strlen($text);
    for ($i = 0; $i < $len; ++$i) {
        $c = $text[$i];
        if (null !== $quote) {
            $current .= $c;
            if ($c === $quote) {
                $quote = null;
            }
            continue;
        }
        if ("'" === $c || '"' === $c) {
            $quote = $c;
        } elseif ('{' === $c || '<' === $c || '(' === $c || '[' === $c) {
            ++$depth;
        } elseif ('}' === $c || ')' === $c || ']' === $c) {
            --$depth;
        } elseif ('>' === $c) {
            // `->` and `=>` are not generic closers.
            $prev = $i > 0 ? $text[$i - 1] : '';
            if ('-' !== $prev && '=' !== $prev) {
                --$depth;
            }
        } elseif ($c === $separator && 0 === $depth) {
            $parts[] = $current;
            $current = '';
            continue;
        }
        $current .= $c;
    }
    $parts[] = $current;

    return $parts;
}

/**
 * Every `@phpstan-type Name <type>` declared in the PHP files under $dir:
 * name => type. Array shapes are recorded as `array{…}` (their body is not
 * needed to classify them).
 *
 * @return array<string, string>
 */
function collectPhpStanAliases(string $dir): array
{
    $aliases = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || 'php' !== $file->getExtension()) {
            continue;
        }
        $content = (string) file_get_contents($file->getPathname());
        $aliases = [...$aliases, ...parsePhpStanAliases($content)];
    }
    ksort($aliases);

    return $aliases;
}

/**
 * @return array<string, string>
 */
function parsePhpStanAliases(string $content): array
{
    $aliases = [];
    preg_match_all('/@phpstan-type\s+(\w+)\s+(.+)$/m', $content, $m, \PREG_SET_ORDER);
    foreach ($m as [, $name, $type]) {
        $type = trim(preg_replace('#\s*\*/\s*$#', '', $type) ?? $type);
        $aliases[$name] = preg_match('/^array\s*\{/', $type) ? 'array{…}' : $type;
    }

    return $aliases;
}

/**
 * Coarse JSON category of a phpstan type (`string`, `number`, `bool`, `array`
 * for lists, `object` for shapes and maps), and the literal values when the type
 * is a closed union of string literals. `null` parts are ignored; a type mixing
 * categories, `mixed` or an unknown name resolves to category null.
 *
 * @param array<string, string> $aliases name => type, see collectPhpStanAliases()
 *
 * @return array{type: string|null, values: list<string>|null}
 */
function resolvePhpStanType(string $type, array $aliases, int $depth = 0): array
{
    $unknown = ['type' => null, 'values' => null];
    if ($depth > 8) {
        return $unknown;
    }

    $categories = [];
    $values = [];
    $closed = true;
    foreach (splitTopLevel(trim($type), '|') as $part) {
        $part = trim($part);
        if ('' === $part || 'null' === strtolower($part)) {
            continue;
        }

        if (preg_match('/^\'([^\']*)\'$|^"([^"]*)"$/', $part, $lm)) {
            $categories['string'] = true;
            $values[] = '' !== $lm[1] ? $lm[1] : ($lm[2] ?? '');
            continue;
        }

        if (\array_key_exists($part, $aliases)) {
            $resolved = resolvePhpStanType($aliases[$part], $aliases, $depth + 1);
        } elseif (null !== ($element = listElementType($part))) {
            // A list: its literal values are those of its elements (JSON arrays of enum strings).
            $resolved = ['type' => 'array', 'values' => resolvePhpStanType($element, $aliases, $depth + 1)['values']];
        } else {
            $resolved = ['type' => classifyPhpStanTypeName($part), 'values' => null];
        }

        if (null === $resolved['type']) {
            return $unknown;
        }
        $categories[$resolved['type']] = true;
        if (null === $resolved['values']) {
            $closed = false;
        } else {
            $values = [...$values, ...$resolved['values']];
        }
    }

    if (1 !== \count($categories)) {
        return $unknown;
    }

    $values = array_values(array_unique($values));
    sort($values);

    return ['type' => array_key_first($categories), 'values' => $closed ? $values : null];
}

/**
 * Element type of `list<T>`, `non-empty-list<T>`, `array<int, T>` or `T[]`, else null.
 */
function listElementType(string $type): ?string
{
    if (preg_match('/^(?:non-empty-)?list\s*<(.+)>$/s', $type, $m)
        || preg_match('/^(?:non-empty-)?array\s*<\s*int\s*,(.+)>$/s', $type, $m)
        || preg_match('/^(\w+)\[\]$/', $type, $m)
    ) {
        return trim($m[1]);
    }

    return null;
}

function classifyPhpStanTypeName(string $type): ?string
{
    $lower = strtolower($type);

    return match (true) {
        str_starts_with($lower, 'array{'), str_starts_with($lower, 'array<string,'), str_starts_with($lower, 'object') => 'object',
        str_starts_with($lower, 'list<'), str_starts_with($lower, 'non-empty-list<'), str_starts_with($lower, 'array<int,'), str_starts_with($lower, 'non-empty-array<int,'), str_ends_with($lower, '[]') => 'array',
        \in_array($lower, ['bool', 'boolean', 'true', 'false'], true) => 'bool',
        \in_array($lower, ['int', 'integer', 'float', 'double', 'positive-int', 'negative-int', 'non-negative-int', 'non-positive-int', 'non-zero-int'], true),
        str_starts_with($lower, 'int<'), (bool) preg_match('/^-?\d+(\.\d+)?$/', $lower) => 'number',
        str_ends_with($lower, 'string') => 'string',
        // An imported shape alias (FooType) declared outside the scanned directory.
        (bool) preg_match('/^[A-Z]\w*Type$/', $type) => 'object',
        default => null,
    };
}
