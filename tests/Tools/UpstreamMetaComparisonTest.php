<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Tools;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../tools/spec/lib/upstream-keyset.php';

/**
 * Offline tests of the required/type/allowed-values comparison behind `castor spec:check:apple|samsung`.
 */
final class UpstreamMetaComparisonTest extends TestCase
{
    public function testRequiredUpstreamButOptionalInModelIsActionable(): void
    {
        $result = compareMeta(
            ['message' => self::up(required: true), 'altText' => self::up(required: false)],
            ['message' => self::model(optional: true), 'altText' => self::model(optional: false)],
        );

        self::assertSame(['Required upstream, optional in model' => ['message']], $result['actionable']);
        self::assertSame(['Optional upstream, required in model' => ['altText']], $result['info']);
    }

    public function testTypeMismatchIsActionableAndUnknownTypesAreInfo(): void
    {
        $result = compareMeta(
            ['expiry' => self::up(type: 'number'), 'links' => self::up(type: 'array'), 'free' => self::up(type: 'string')],
            ['expiry' => self::model(type: 'string', raw: 'string'), 'links' => self::model(type: 'array'), 'free' => self::model(type: null, raw: 'mixed')],
        );

        self::assertSame(['Type mismatch' => ['expiry (upstream number, model string)']], $result['actionable']);
        self::assertSame(['Type not compared' => ['free (mixed)']], $result['info']);
    }

    public function testAllowedValuesMustBeCoveredByTheModelLiterals(): void
    {
        $result = compareMeta(
            [
                'format' => self::up(allowedValues: ['QR', 'PDF417', 'NEW']),
                'color' => self::up(allowedValues: ['dark', 'light']),
                'note' => self::up(allowedValues: ['a']),
            ],
            [
                'format' => self::model(values: ['PDF417', 'QR', 'OLD']),
                'color' => self::model(values: ['dark', 'light']),
                'note' => self::model(values: null),
            ],
        );

        self::assertSame(['Allowed values missing in model' => ['format (NEW)']], $result['actionable']);
        self::assertSame([
            'Upstream enumerates values, model accepts any' => ['note (a)'],
            'Values only in model' => ['format (OLD)'],
        ], $result['info']);
    }

    public function testIndexPlaceholdersAndAllowlistedKeys(): void
    {
        $result = compareMeta(
            ['text{i}' => self::up(required: true), 'skipped' => self::up(required: true)],
            ['text1' => self::model(optional: true), 'text2' => self::model(optional: false), 'skipped' => self::model(optional: true)],
            ['skipped'],
        );

        self::assertSame(['Required upstream, optional in model' => ['text1']], $result['actionable']);
    }

    public function testSnapshotMetadataChanges(): void
    {
        $diff = diffMetaSnapshot(
            ['a' => ['required' => true, 'type' => 'string', 'allowedValues' => null, 'maxLength' => 64], 'new' => ['required' => true, 'type' => null, 'allowedValues' => null]],
            ['a' => ['required' => false, 'type' => 'string', 'allowedValues' => null, 'maxLength' => 32]],
        );

        self::assertSame(['a.required (false → true)'], $diff['actionable']);
        self::assertSame(['a.maxLength (32 → 64)'], $diff['info']);
    }

    public function testNormalizesListKeysToArrays(): void
    {
        self::assertSame(
            ['e' => [
                'data' => ['required' => true, 'type' => 'array', 'allowedValues' => null],
                'title' => ['required' => false, 'type' => 'string', 'allowedValues' => null, 'maxLength' => 32],
            ]],
            normalizeUpstreamMeta(['e' => [
                'title' => ['required' => false, 'type' => 'string', 'rawType' => 'String(32)', 'maxLength' => 32, 'allowedValues' => null],
                'data[]' => ['required' => true, 'type' => 'object', 'allowedValues' => null],
            ]]),
        );
    }

    public function testReportFailsOnMetadataMismatchUnlessAllowlisted(): void
    {
        $upstream = ['barcode' => ['message']];
        $meta = ['barcode' => ['message' => self::up(required: true)]];
        $model = ['barcode' => ['message' => self::model(optional: true)]];

        ob_start();
        $failing = reportUpstreamDrift('Test', 'spec:baseline:test', $upstream, [], $upstream, $upstream, ['keys' => [], 'meta' => []], $meta, $meta, $model);
        $output = (string) ob_get_clean();

        ob_start();
        $allowlisted = reportUpstreamDrift('Test', 'spec:baseline:test', $upstream, [], $upstream, $upstream, ['keys' => [], 'meta' => ['barcode' => ['message' => 'why']]], $meta, $meta, $model);
        ob_end_clean();

        self::assertSame(1, $failing);
        self::assertStringContainsString('Required upstream, optional in model', $output);
        self::assertSame(0, $allowlisted);
    }

    public function testReportFailsWhenTheSnapshotPredatesMetadata(): void
    {
        $upstream = ['barcode' => ['message']];
        $meta = ['barcode' => ['message' => self::up(required: true)]];

        ob_start();
        $result = reportUpstreamDrift('Test', 'spec:baseline:test', $upstream, [], $upstream, $upstream, ['keys' => [], 'meta' => []], $meta, null, ['barcode' => ['message' => self::model()]]);
        $output = (string) ob_get_clean();

        self::assertSame(1, $result);
        self::assertStringContainsString('no per-key metadata', $output);
    }

    /**
     * @param list<string>|null $allowedValues
     *
     * @return array{required: bool|null, type: string|null, allowedValues: list<string>|null}
     */
    private static function up(?bool $required = null, ?string $type = null, ?array $allowedValues = null): array
    {
        return ['required' => $required, 'type' => $type, 'allowedValues' => $allowedValues];
    }

    /**
     * @param list<string>|null $values
     *
     * @return array{optional: bool, type: string|null, values: list<string>|null, raw: string}
     */
    private static function model(bool $optional = false, ?string $type = 'string', ?array $values = null, string $raw = 'string'): array
    {
        return ['optional' => $optional, 'type' => $type, 'values' => $values, 'raw' => $raw];
    }
}
