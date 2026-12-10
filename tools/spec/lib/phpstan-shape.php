<?php

declare(strict_types=1);

/*
 * Shared helpers for the tools/spec scripts: extract the top-level keys of a
 * `@phpstan-type Foo array{...}` shape from a PHP model file.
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

    return extractTopLevelShapeKeys($body);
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
    $lines = [];
    foreach (preg_split('/\R/', $body) ?: [] as $line) {
        $line = preg_replace('/^\s*\*(?!\/)\s?/', '', $line) ?? $line;
        $line = preg_replace('#^\s*//.*$#', '', $line) ?? $line;
        $lines[] = $line;
    }
    $body = implode("\n", $lines);

    $rawEntries = [];
    $depth = 0;
    $current = '';
    $quote = null;
    $len = \strlen($body);
    for ($i = 0; $i < $len; ++$i) {
        $c = $body[$i];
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
            $prev = $i > 0 ? $body[$i - 1] : '';
            if ('-' !== $prev && '=' !== $prev) {
                --$depth;
            }
        } elseif (',' === $c && 0 === $depth) {
            $rawEntries[] = $current;
            $current = '';
            continue;
        }
        $current .= $c;
    }
    $rawEntries[] = $current;

    $entries = [];
    foreach ($rawEntries as $entry) {
        $entry = trim($entry);
        if ('' === $entry) {
            continue;
        }
        if (!preg_match('/^(?:\'([^\']+)\'|"([^"]+)"|([a-zA-Z_][a-zA-Z0-9_]*))\??\s*:/', $entry, $km)) {
            continue;
        }
        $key = match (true) {
            '' !== $km[1] => $km[1],
            '' !== ($km[2] ?? '') => $km[2],
            default => $km[3],
        };
        $entries[$key] = trim(substr($entry, \strlen($km[0])));
    }

    return $entries;
}
