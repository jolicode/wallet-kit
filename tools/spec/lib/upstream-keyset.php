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
 * `check` exit codes:
 *   0 — upstream unchanged since the snapshot and every upstream key is modeled, deprecated or allowlisted
 *   1 — upstream changed since the snapshot, or a current upstream key is neither modeled nor allowlisted
 *   2 — runtime error (fetch/parse failure, missing snapshot, page or table gone)
 */

require_once __DIR__ . '/phpstan-shape.php';

/**
 * @phpstan-type Keyset array<string, list<string>>
 * @phpstan-type Config array{
 *     label: string,
 *     script: string,
 *     baselineTask: string,
 *     modelDir: string,
 *     modelEntities: array<string, array{0: string, 1: string, 2?: list<string>}>,
 *     snapshotPath: string,
 *     allowlistPath: string,
 *     fetchUpstream: callable(): array{sources: Keyset, entities: Keyset, deprecated: Keyset},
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
            echo encodeKeysetJson(['entities' => buildModelKeyset($config['modelDir'], $config['modelEntities'])]);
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
        $baseline = loadSnapshot($config['snapshotPath'], $config['baselineTask']);
        $allowlist = loadAllowlist($config['allowlistPath']);
    } catch (Throwable $e) {
        fwrite(\STDERR, "{$config['label']}: {$e->getMessage()}\n");
        exit(2);
    }

    exit(reportUpstreamDrift($config['label'], $config['baselineTask'], $snapshot['entities'], $snapshot['deprecated'], $baseline, $model, $allowlist));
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
        $pattern = '/^' . str_replace('\\{i\\}', '\\d+', preg_quote($key, '/')) . '$/';
        $matches = preg_grep($pattern, $modelKeys);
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
 * @return array<string, list<string>>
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

    return sortKeyset($out);
}

/**
 * Allowlist file: `return ['entity' => ['key' => 'why it is not modeled', ...], ...];`
 *
 * @return array<string, array<string, string>>
 */
function loadAllowlist(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $data = require $path;
    if (!\is_array($data)) {
        throw new RuntimeException("Allowlist {$path} must return an array.");
    }

    return $data;
}

/**
 * @param array<string, list<string>>          $upstream
 * @param array<string, list<string>>          $deprecated
 * @param array<string, list<string>>          $baseline
 * @param array<string, list<string>>          $model
 * @param array<string, array<string, string>> $allowlist
 */
function reportUpstreamDrift(string $label, string $baselineTask, array $upstream, array $deprecated, array $baseline, array $model, array $allowlist): int
{
    $actionable = false;
    $entities = array_unique([...array_keys($upstream), ...array_keys($baseline)]);
    sort($entities);

    foreach ($entities as $entity) {
        $live = $upstream[$entity] ?? [];
        $snap = $baseline[$entity] ?? [];
        $allowed = array_keys($allowlist[$entity] ?? []);
        ['missing' => $missing, 'extra' => $extraInModel] = compareKeys($live, $model[$entity] ?? []);

        $addedUpstream = array_values(array_diff($live, $snap));
        $removedUpstream = array_values(array_diff($snap, $live));
        $missingDeprecated = array_values(array_intersect(array_diff($missing, $allowed), $deprecated[$entity] ?? []));
        $missingInModel = array_values(array_diff($missing, $allowed, $missingDeprecated));
        $staleAllowlist = array_values(array_diff($allowed, $missing));

        if ([] === $addedUpstream && [] === $removedUpstream && [] === $missingInModel && [] === $missingDeprecated && [] === $extraInModel && [] === $staleAllowlist) {
            continue;
        }

        echo "\n[{$entity}]\n";
        $lines = [
            'Added upstream since snapshot' => $addedUpstream,
            'Removed upstream since snapshot' => $removedUpstream,
            'Missing in model' => $missingInModel,
            '(info) Deprecated upstream, not modeled' => $missingDeprecated,
            '(info) Extra in model' => $extraInModel,
            '(info) Stale allowlist entries' => $staleAllowlist,
        ];
        foreach ($lines as $title => $keys) {
            if ([] !== $keys) {
                echo '  ' . str_pad($title . ':', 42) . implode(', ', $keys) . "\n";
            }
        }

        if ([] !== $addedUpstream || [] !== $removedUpstream || [] !== $missingInModel) {
            $actionable = true;
        }
    }

    echo "\n";
    if (!$actionable) {
        echo "OK: {$label} upstream matches the snapshot and every upstream key is modeled, deprecated or allowlisted.\n";

        return 0;
    }

    echo "{$label}: drift found. Model or allowlist the missing keys; once upstream changes are reviewed, refresh the snapshot with `castor {$baselineTask}`.\n";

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
