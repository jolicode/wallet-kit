<?php

declare(strict_types=1);

/*
 * Shared driver for the Apple and Samsung upstream keyset checks.
 *
 * Each script describes:
 *   - which phpstan array shapes model which upstream entity (model side),
 *   - how to fetch the upstream key list per entity (upstream side),
 *   - a hand-curated allowlist of upstream keys deliberately not modeled.
 *
 * Commands:
 *   model     — print the model keyset (offline)
 *   upstream  — print the live upstream keyset
 *   check     — compare live upstream to the model and to the snapshot
 *   baseline  — overwrite the upstream snapshot JSON with the live keyset
 *
 * Besides key names, `check` compares the metadata upstream publishes per key
 * (`meta`: required, coarse JSON type, allowed values) with the shapes:
 *   - required upstream, optional (`key?:`) in the shape        → actionable
 *   - upstream allowed value missing from the shape's literal union → actionable
 *   - JSON type mismatch (string / number / bool / array / object)  → actionable
 *   - optional upstream but required in the shape, upstream enumerating values
 *     for an open `string`, model-only literal values, unknown types and
 *     Samsung length limits are informational.
 * A key listed under `'@meta'` in the allowlist skips these metadata checks.
 *
 * `check` exit codes:
 *   0 — upstream unchanged since the snapshot (keys and metadata), every upstream key is modeled,
 *       deprecated or allowlisted, and no actionable metadata mismatch
 *   1 — upstream changed since the snapshot, a current upstream key is neither modeled nor
 *       allowlisted, or an actionable metadata mismatch
 *   2 — runtime error (fetch/parse failure, missing snapshot, page or table gone)
 */

require_once __DIR__ . '/phpstan-shape.php';

/**
 * @phpstan-type Keyset array<string, list<string>>
 * @phpstan-type UpstreamMeta array{required: bool|null, type: string|null, allowedValues: list<string>|null, rawType?: string, maxLength?: int|null}
 * @phpstan-type MetaSet array<string, array<string, UpstreamMeta>>
 * @phpstan-type Config array{
 *     label: string,
 *     script: string,
 *     baselineTask: string,
 *     modelDir: string,
 *     modelEntities: array<string, array{0: string, 1: string, 2?: list<string>}>,
 *     snapshotPath: string,
 *     allowlistPath: string,
 *     fetchUpstream: callable(): array{sources: Keyset, entities: Keyset, deprecated: Keyset, meta: MetaSet},
 * }
 *
 * @param Config       $config
 * @param list<string> $argv
 */
function runUpstreamKeysetCommand(array $config, array $argv): never
{
    $cmd = $argv[1] ?? '';
    if (!\in_array($cmd, ['model', 'upstream', 'check', 'baseline'], true)) {
        fwrite(\STDERR, "Usage: php {$config['script']} model|upstream|check|baseline\n");
        exit(2);
    }

    try {
        if ('model' === $cmd) {
            echo encodeKeysetJson([
                'entities' => buildModelKeyset($config['modelDir'], $config['modelEntities']),
                'meta' => buildModelMeta($config['modelDir'], $config['modelEntities']),
            ]);
            exit(0);
        }

        $upstream = ($config['fetchUpstream'])();
        foreach ($upstream['entities'] as $entity => $keys) {
            if ([] === $keys) {
                throw new RuntimeException("Upstream returned no keys for '{$entity}' (page moved or table layout changed?).");
            }
        }
        $snapshot = [
            'sources' => sortKeyset($upstream['sources']),
            'entities' => sortKeyset(array_map(normalizeUpstreamKeys(...), $upstream['entities'])),
            'deprecated' => sortKeyset(array_filter(array_map(normalizeUpstreamKeys(...), $upstream['deprecated']))),
            'meta' => normalizeUpstreamMeta($upstream['meta']),
        ];

        if ('upstream' === $cmd) {
            echo encodeKeysetJson($snapshot);
            exit(0);
        }

        if ('baseline' === $cmd) {
            if (false === file_put_contents($config['snapshotPath'], encodeKeysetJson($snapshot))) {
                throw new RuntimeException("Could not write {$config['snapshotPath']}");
            }
            echo "Wrote {$config['snapshotPath']}\n";
            exit(0);
        }

        $model = buildModelKeyset($config['modelDir'], $config['modelEntities']);
        $modelMeta = buildModelMeta($config['modelDir'], $config['modelEntities']);
        $baseline = loadSnapshot($config['snapshotPath'], $config['baselineTask']);
        $allowlist = loadAllowlist($config['allowlistPath']);
    } catch (Throwable $e) {
        fwrite(\STDERR, "{$config['label']}: {$e->getMessage()}\n");
        exit(2);
    }

    exit(reportUpstreamDrift(
        $config['label'],
        $config['baselineTask'],
        $snapshot['entities'],
        $snapshot['deprecated'],
        $baseline['entities'],
        $model,
        $allowlist,
        $snapshot['meta'],
        $baseline['meta'],
        $modelMeta,
    ));
}

/**
 * Keep the comparable metadata fields, strip `[]` from keys, sort.
 *
 * @param array<string, array<string, array<string, mixed>>> $meta
 *
 * @return array<string, array<string, array{required: bool|null, type: string|null, allowedValues: list<string>|null, maxLength?: int|null}>>
 */
function normalizeUpstreamMeta(array $meta): array
{
    $out = [];
    foreach ($meta as $entity => $keys) {
        $out[$entity] = [];
        foreach ($keys as $key => $m) {
            $entry = [
                'required' => \is_bool($m['required'] ?? null) ? $m['required'] : null,
                'type' => \is_string($m['type'] ?? null) ? $m['type'] : null,
                'allowedValues' => \is_array($m['allowedValues'] ?? null) ? array_values($m['allowedValues']) : null,
            ];
            // `membership[]`, `data[]`: the key holds a list of what the row describes.
            if (str_ends_with((string) $key, '[]') && null !== $entry['type']) {
                $entry['type'] = 'array';
            }
            if (\array_key_exists('maxLength', $m)) {
                $entry['maxLength'] = \is_int($m['maxLength']) ? $m['maxLength'] : null;
            }
            $out[$entity][preg_replace('/\[\]$/', '', (string) $key) ?? (string) $key] = $entry;
        }
        ksort($out[$entity], \SORT_STRING);
    }
    ksort($out);

    return $out;
}

/**
 * `membership[]` documents a list-valued key: the JSON key is `membership`.
 *
 * @param list<string> $keys
 *
 * @return list<string>
 */
function normalizeUpstreamKeys(array $keys): array
{
    return array_map(static fn (string $k): string => preg_replace('/\[\]$/', '', $k) ?? $k, $keys);
}

/**
 * Upstream keys may use an index placeholder (`text{i}`, `serial{i}.value`);
 * the model spells out each index (`text1`, `serial1.value`).
 *
 * @param list<string> $upstreamKeys
 * @param list<string> $modelKeys
 *
 * @return array{missing: list<string>, extra: list<string>}
 */
function compareKeys(array $upstreamKeys, array $modelKeys): array
{
    $missing = [];
    $covered = [];
    foreach ($upstreamKeys as $key) {
        $matches = modelKeysFor($key, $modelKeys);
        if ([] === $matches) {
            $missing[] = $key;
        }
        $covered = [...$covered, ...$matches];
    }

    return ['missing' => $missing, 'extra' => array_values(array_diff($modelKeys, $covered))];
}

/**
 * @param array<string, array{0: string, 1: string, 2?: list<string>}> $entities
 *
 * @return array<string, list<string>>
 */
function buildModelKeyset(string $modelDir, array $entities): array
{
    $out = [];
    foreach ($entities as $name => $spec) {
        $path = $modelDir . '/' . $spec[0];
        $content = is_file($path) ? file_get_contents($path) : false;
        if (false === $content) {
            throw new RuntimeException("Could not read model file: {$path}");
        }
        $out[$name] = extractPhpStanShapeKeys($content, $spec[1], $spec[2] ?? []);
    }

    return sortKeyset($out);
}

/**
 * Optional marker, JSON type category and literal values of every model key.
 *
 * @param array<string, array{0: string, 1: string, 2?: list<string>}> $entities
 *
 * @return array<string, array<string, array{optional: bool, type: string|null, values: list<string>|null, raw: string}>>
 */
function buildModelMeta(string $modelDir, array $entities): array
{
    $aliases = collectPhpStanAliases($modelDir);
    $out = [];
    foreach ($entities as $name => $spec) {
        $path = $modelDir . '/' . $spec[0];
        $content = is_file($path) ? file_get_contents($path) : false;
        if (false === $content) {
            throw new RuntimeException("Could not read model file: {$path}");
        }
        $out[$name] = [];
        foreach (extractPhpStanShapeEntries($content, $spec[1], $spec[2] ?? []) as $key => $entry) {
            $resolved = resolvePhpStanType($entry['type'], $aliases);
            $out[$name][$key] = ['optional' => $entry['optional'], 'type' => $resolved['type'], 'values' => $resolved['values'], 'raw' => $entry['type']];
        }
    }
    ksort($out);

    return $out;
}

/**
 * @return array{entities: array<string, list<string>>, meta: array<string, array<string, array<string, mixed>>>|null}
 */
function loadSnapshot(string $path, string $baselineTask): array
{
    if (!is_file($path)) {
        throw new RuntimeException("Missing snapshot {$path}. Run: castor {$baselineTask}");
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!\is_array($data) || !\array_key_exists('entities', $data) || !\is_array($data['entities'])) {
        throw new RuntimeException("Invalid snapshot {$path}. Run: castor {$baselineTask}");
    }

    $out = [];
    foreach ($data['entities'] as $entity => $keys) {
        $out[(string) $entity] = array_values(array_filter((array) $keys, 'is_string'));
    }

    $meta = \array_key_exists('meta', $data) && \is_array($data['meta']) ? $data['meta'] : null;

    return ['entities' => sortKeyset($out), 'meta' => $meta];
}

/**
 * Allowlist file:
 *
 *     return ['entity' => [
 *         'key' => 'why it is not modeled',
 *         '@meta' => ['key' => 'why its required/type/values differ from upstream'],
 *     ]];
 *
 * @return array{keys: array<string, array<string, string>>, meta: array<string, array<string, string>>}
 */
function loadAllowlist(string $path): array
{
    if (!is_file($path)) {
        return ['keys' => [], 'meta' => []];
    }
    $data = require $path;
    if (!\is_array($data)) {
        throw new RuntimeException("Allowlist {$path} must return an array.");
    }

    $keys = [];
    $meta = [];
    foreach ($data as $entity => $entries) {
        if (!\is_array($entries)) {
            throw new RuntimeException("Allowlist {$path}: entry '{$entity}' must be an array.");
        }
        $meta[$entity] = \is_array($entries['@meta'] ?? null) ? $entries['@meta'] : [];
        unset($entries['@meta']);
        $keys[$entity] = $entries;
    }

    return ['keys' => $keys, 'meta' => $meta];
}

/**
 * Model keys an upstream key covers (`text{i}` covers `text1`, `text2`…).
 *
 * @param list<string> $modelKeys
 *
 * @return list<string>
 */
function modelKeysFor(string $upstreamKey, array $modelKeys): array
{
    $pattern = '/^' . str_replace('\\{i\\}', '\\d+', preg_quote($upstreamKey, '/')) . '$/';

    return array_values(preg_grep($pattern, $modelKeys) ?: []);
}

/**
 * Compare what upstream publishes per key with the shape.
 *
 * @param array<string, array<string, mixed>>                                                         $upstreamMeta key => {required, type, allowedValues, maxLength?}
 * @param array<string, array{optional: bool, type: string|null, values: list<string>|null, raw: string}> $modelMeta
 * @param list<string>                                                                                $skip         upstream keys whose metadata is allowlisted
 *
 * @return array{actionable: array<string, list<string>>, info: array<string, list<string>>}
 */
function compareMeta(array $upstreamMeta, array $modelMeta, array $skip = []): array
{
    $actionable = ['Required upstream, optional in model' => [], 'Allowed values missing in model' => [], 'Type mismatch' => []];
    $info = ['Optional upstream, required in model' => [], 'Upstream enumerates values, model accepts any' => [], 'Values only in model' => [], 'Type not compared' => []];

    $modelKeys = array_map('strval', array_keys($modelMeta));
    foreach ($upstreamMeta as $upstreamKey => $up) {
        $upstreamKey = (string) $upstreamKey;
        if (\in_array($upstreamKey, $skip, true)) {
            continue;
        }
        foreach (modelKeysFor($upstreamKey, $modelKeys) as $key) {
            $model = $modelMeta[$key];

            if (true === ($up['required'] ?? null) && $model['optional']) {
                $actionable['Required upstream, optional in model'][] = $key;
            } elseif (false === ($up['required'] ?? null) && !$model['optional']) {
                $info['Optional upstream, required in model'][] = $key;
            }

            $upType = $up['type'] ?? null;
            if (null !== $upType && null !== $model['type'] && $upType !== $model['type']) {
                $actionable['Type mismatch'][] = "{$key} (upstream {$upType}, model {$model['type']})";
            } elseif (null !== $upType && null === $model['type']) {
                $info['Type not compared'][] = "{$key} ({$model['raw']})";
            }

            $allowed = $up['allowedValues'] ?? null;
            if (\is_array($allowed) && [] !== $allowed) {
                if (null === $model['values']) {
                    $info['Upstream enumerates values, model accepts any'][] = $key . ' (' . implode('|', $allowed) . ')';
                } else {
                    $missing = array_values(array_diff($allowed, $model['values']));
                    $extra = array_values(array_diff($model['values'], $allowed));
                    if ([] !== $missing) {
                        $actionable['Allowed values missing in model'][] = $key . ' (' . implode('|', $missing) . ')';
                    }
                    if ([] !== $extra) {
                        $info['Values only in model'][] = $key . ' (' . implode('|', $extra) . ')';
                    }
                }
            }
        }
    }

    return ['actionable' => array_filter($actionable), 'info' => array_filter($info)];
}

/**
 * Metadata fields that changed between the snapshot and the live spec. A change
 * of Samsung's documented length (`maxLength`) is informational.
 *
 * @param array<string, array<string, mixed>> $live
 * @param array<string, array<string, mixed>> $snapshot
 *
 * @return array{actionable: list<string>, info: list<string>}
 */
function diffMetaSnapshot(array $live, array $snapshot): array
{
    $actionable = [];
    $info = [];
    foreach ($live as $key => $now) {
        if (!\array_key_exists($key, $snapshot)) {
            continue; // reported as "Added upstream since snapshot"
        }
        $before = $snapshot[$key];
        foreach (['required', 'type', 'allowedValues'] as $field) {
            if (($now[$field] ?? null) !== ($before[$field] ?? null)) {
                $actionable[] = "{$key}.{$field} (" . json_encode($before[$field] ?? null) . ' → ' . json_encode($now[$field] ?? null) . ')';
            }
        }
        if (\array_key_exists('maxLength', $now) && ($now['maxLength'] ?? null) !== ($before['maxLength'] ?? null)) {
            $info[] = "{$key}.maxLength (" . json_encode($before['maxLength'] ?? null) . ' → ' . json_encode($now['maxLength']) . ')';
        }
    }

    return ['actionable' => $actionable, 'info' => $info];
}

/**
 * @param array<string, list<string>>                                                                                       $upstream
 * @param array<string, list<string>>                                                                                       $deprecated
 * @param array<string, list<string>>                                                                                       $baseline
 * @param array<string, list<string>>                                                                                       $model
 * @param array{keys: array<string, array<string, string>>, meta: array<string, array<string, string>>}                    $allowlist
 * @param array<string, array<string, array<string, mixed>>>                                                                $upstreamMeta
 * @param array<string, array<string, array<string, mixed>>>|null                                                           $baselineMeta null: the snapshot predates metadata
 * @param array<string, array<string, array{optional: bool, type: string|null, values: list<string>|null, raw: string}>>   $modelMeta
 */
function reportUpstreamDrift(
    string $label,
    string $baselineTask,
    array $upstream,
    array $deprecated,
    array $baseline,
    array $model,
    array $allowlist,
    array $upstreamMeta,
    ?array $baselineMeta,
    array $modelMeta,
): int {
    $actionable = false;
    $entities = array_unique([...array_keys($upstream), ...array_keys($baseline)]);
    sort($entities);

    if (null === $baselineMeta && [] !== $upstreamMeta) {
        echo "\nThe snapshot has no per-key metadata (required, type, allowed values).\n";
        $actionable = true;
        $baselineMeta = [];
    }

    foreach ($entities as $entity) {
        $live = $upstream[$entity] ?? [];
        $snap = $baseline[$entity] ?? [];
        $allowed = array_keys($allowlist['keys'][$entity] ?? []);
        $allowedMeta = array_map('strval', array_keys($allowlist['meta'][$entity] ?? []));
        ['missing' => $missing, 'extra' => $extraInModel] = compareKeys($live, $model[$entity] ?? []);

        $addedUpstream = array_values(array_diff($live, $snap));
        $removedUpstream = array_values(array_diff($snap, $live));
        $missingDeprecated = array_values(array_intersect(array_diff($missing, $allowed), $deprecated[$entity] ?? []));
        $missingInModel = array_values(array_diff($missing, $allowed, $missingDeprecated));
        $staleAllowlist = array_values(array_diff($allowed, $missing));

        $meta = compareMeta($upstreamMeta[$entity] ?? [], $modelMeta[$entity] ?? [], $allowedMeta);
        $metaSnapshot = diffMetaSnapshot($upstreamMeta[$entity] ?? [], $baselineMeta[$entity] ?? []);
        $staleMetaAllowlist = array_values(array_diff($allowedMeta, array_keys($upstreamMeta[$entity] ?? [])));

        $lines = [
            'Added upstream since snapshot' => $addedUpstream,
            'Removed upstream since snapshot' => $removedUpstream,
            'Metadata changed upstream since snapshot' => $metaSnapshot['actionable'],
            'Missing in model' => $missingInModel,
            ...$meta['actionable'],
            '(info) Deprecated upstream, not modeled' => $missingDeprecated,
            '(info) Extra in model' => $extraInModel,
            '(info) Stale allowlist entries' => $staleAllowlist,
            '(info) Stale @meta allowlist entries' => $staleMetaAllowlist,
            '(info) Length changed upstream since snapshot' => $metaSnapshot['info'],
        ];
        foreach ($meta['info'] as $title => $keys) {
            $lines['(info) ' . $title] = $keys;
        }

        if ([] === array_filter($lines)) {
            continue;
        }

        echo "\n[{$entity}]\n";
        foreach ($lines as $title => $keys) {
            if ([] !== $keys) {
                echo '  ' . str_pad($title . ':', 48) . implode(', ', $keys) . "\n";
            }
        }

        if ([] !== $addedUpstream || [] !== $removedUpstream || [] !== $missingInModel || [] !== $metaSnapshot['actionable'] || [] !== $meta['actionable']) {
            $actionable = true;
        }
    }

    echo "\n";
    if (!$actionable) {
        echo "OK: {$label} upstream matches the snapshot, every upstream key is modeled, deprecated or allowlisted, and its required/type/allowed values agree with the model.\n";

        return 0;
    }

    echo "{$label}: drift found. Fix the model or allowlist the key (`'@meta'` for required/type/value differences); once upstream changes are reviewed, refresh the snapshot with `castor {$baselineTask}`.\n";

    return 1;
}

function httpGet(string $url, string $accept = '*/*'): string
{
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 30,
            'ignore_errors' => true,
            'header' => "Accept: {$accept}\r\nUser-Agent: wallet-kit-spec-check\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
            $status = (int) $m[1]; // last status line wins (after redirects)
        }
    }

    if (!\is_string($body) || 200 !== $status || '' === $body) {
        throw new RuntimeException("GET {$url} failed (HTTP {$status}).");
    }

    return $body;
}

/**
 * @template T of array<array-key, list<string>>
 *
 * @param T $keyset
 *
 * @return T
 */
function sortKeyset(array $keyset): array
{
    foreach ($keyset as $k => $list) {
        $list = array_values(array_unique($list));
        sort($list);
        $keyset[$k] = $list;
    }
    ksort($keyset);

    return $keyset;
}

/**
 * @param array<string, mixed> $data
 */
function encodeKeysetJson(array $data): string
{
    return json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n";
}
