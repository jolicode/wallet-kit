<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../tools/spec/lib/phpstan-shape.php';

final class PhpStanShapeTest extends TestCase
{
    private const MODEL = <<<'PHP'
        <?php
        /**
         * @phpstan-import-type BarcodeFormat from BarcodeFormatEnum
         *
         * @phpstan-type Color 'dark'|'light'
         * @phpstan-type ColorAlias Color
         * @phpstan-type BarcodeType array{
         *     format: BarcodeFormat,
         *     'barcode.value'?: string,
         *     altText?: string|null,
         *     colors?: list<ColorAlias>,
         *     // A comment line.
         *     nested?: array{a: int, b?: bool},
         * }
         * @phpstan-type OtherType array{x: int}
         */
        class Barcode {}
        PHP;

    public function testEntriesKeepOptionalMarkerAndType(): void
    {
        self::assertSame([
            'altText' => ['optional' => true, 'type' => 'string|null'],
            'barcode.value' => ['optional' => true, 'type' => 'string'],
            'colors' => ['optional' => true, 'type' => 'list<ColorAlias>'],
            'format' => ['optional' => false, 'type' => 'BarcodeFormat'],
            'nested' => ['optional' => true, 'type' => 'array{a: int, b?: bool}'],
        ], extractPhpStanShapeEntries(self::MODEL, 'BarcodeType'));
    }

    public function testEntriesDescendIntoNestedShapes(): void
    {
        self::assertSame([
            'a' => ['optional' => false, 'type' => 'int'],
            'b' => ['optional' => true, 'type' => 'bool'],
        ], extractPhpStanShapeEntries(self::MODEL, 'BarcodeType', ['nested']));
        self::assertSame(['a', 'b'], extractPhpStanShapeKeys(self::MODEL, 'BarcodeType', ['nested']));
    }

    public function testMissingShapeThrows(): void
    {
        $this->expectException(\RuntimeException::class);

        extractPhpStanShapeEntries(self::MODEL, 'NopeType');
    }

    public function testListsShapeAliasesOnly(): void
    {
        self::assertSame(['BarcodeType', 'OtherType'], listPhpStanShapeAliases(self::MODEL));
    }

    /**
     * @param array{type: string|null, values: list<string>|null} $expected
     */
    #[DataProvider('types')]
    public function testResolvesTypes(string $type, array $expected): void
    {
        $aliases = [
            ...parsePhpStanAliases(self::MODEL),
            'BarcodeFormat' => "'PKBarcodeFormatQR'|'PKBarcodeFormatPDF417'",
        ];

        self::assertSame($expected, resolvePhpStanType($type, $aliases));
    }

    /**
     * @return iterable<string, array{string, array{type: string|null, values: list<string>|null}}>
     */
    public static function types(): iterable
    {
        yield 'string' => ['string', ['type' => 'string', 'values' => null]];
        yield 'nullable string' => ['string|null', ['type' => 'string', 'values' => null]];
        yield 'literal alias' => ['BarcodeFormat', ['type' => 'string', 'values' => ['PKBarcodeFormatPDF417', 'PKBarcodeFormatQR']]];
        yield 'alias of alias' => ['ColorAlias', ['type' => 'string', 'values' => ['dark', 'light']]];
        yield 'inline literals' => ["'Y'|'N'", ['type' => 'string', 'values' => ['N', 'Y']]];
        yield 'literal and string is open' => ["'Y'|string", ['type' => 'string', 'values' => null]];
        yield 'int' => ['int', ['type' => 'number', 'values' => null]];
        yield 'bool' => ['bool', ['type' => 'bool', 'values' => null]];
        yield 'list of strings' => ['list<string>', ['type' => 'array', 'values' => null]];
        yield 'list of literals' => ['list<ColorAlias>', ['type' => 'array', 'values' => ['dark', 'light']]];
        yield 'shape' => ['array{a: int}', ['type' => 'object', 'values' => null]];
        yield 'local shape alias' => ['OtherType', ['type' => 'object', 'values' => null]];
        yield 'imported shape alias' => ['SemanticTagsType', ['type' => 'object', 'values' => null]];
        yield 'mixed' => ['mixed', ['type' => null, 'values' => null]];
        yield 'mixed categories' => ['int|string', ['type' => null, 'values' => null]];
    }
}
