<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../tools/spec/lib/apple-docc.php';
require_once __DIR__ . '/../../tools/spec/lib/samsung-spec.php';

/**
 * Offline tests of the Apple DocC and Samsung HTML parsers behind `castor spec:check:*`.
 */
final class UpstreamParsersTest extends TestCase
{
    public function testParsesAppleDoccProperties(): void
    {
        $doc = ['primaryContentSections' => [
            ['kind' => 'content'],
            ['kind' => 'properties', 'items' => [
                [
                    'name' => 'format',
                    'required' => true,
                    'type' => [['kind' => 'text', 'text' => 'string']],
                    'attributes' => [['kind' => 'allowedValues', 'values' => ['PKBarcodeFormatQR', 'PKBarcodeFormatAztec']]],
                ],
                ['name' => 'altText', 'required' => false, 'type' => [['kind' => 'text', 'text' => 'localizable string']], 'attributes' => []],
                ['name' => 'barcodes', 'type' => [['text' => '['], ['kind' => 'typeIdentifier', 'text' => 'Pass.Barcodes'], ['text' => ']']]],
                ['name' => 'barcode', 'deprecated' => true, 'required' => false, 'type' => [['kind' => 'typeIdentifier', 'text' => 'Pass.Barcode']]],
            ]],
        ]];

        $parsed = parseAppleDoccProperties($doc, 'fixture');

        self::assertSame(['format', 'altText', 'barcodes', 'barcode'], $parsed['names']);
        self::assertSame(['barcode'], $parsed['deprecated']);
        self::assertSame(
            ['required' => true, 'type' => 'string', 'rawType' => 'string', 'allowedValues' => ['PKBarcodeFormatAztec', 'PKBarcodeFormatQR']],
            $parsed['meta']['format'],
        );
        self::assertSame(['required' => false, 'type' => 'string', 'rawType' => 'localizable string', 'allowedValues' => null], $parsed['meta']['altText']);
        self::assertSame(['required' => null, 'type' => 'array', 'rawType' => '[Pass.Barcodes]', 'allowedValues' => null], $parsed['meta']['barcodes']);
        self::assertSame('object', $parsed['meta']['barcode']['type']);
    }

    public function testAppleDoccWithoutPropertiesFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DocC layout changed?');

        parseAppleDoccProperties(['primaryContentSections' => [['kind' => 'content']]], 'fixture');
    }

    #[DataProvider('appleTypes')]
    public function testAppleTypeCategory(string $raw, ?string $expected): void
    {
        self::assertSame($expected, appleTypeCategory($raw));
    }

    /**
     * @return iterable<array{string, string|null}>
     */
    public static function appleTypes(): iterable
    {
        yield ['string', 'string'];
        yield ['localizable string', 'string'];
        yield ['number', 'number'];
        yield ['16-bit unsigned integer', 'number'];
        yield ['boolean', 'bool'];
        yield ['[string]', 'array'];
        yield ['SemanticTags', 'object'];
        yield ['Pass.NFC', 'object'];
        yield ['localizable string, ISO 8601 date, or number', null];
        yield ['any JSON data', null];
    }

    public function testParsesSamsungSpecTables(): void
    {
        $html = <<<'HTML'
            <html><body>
            <table><tr><th>Type</th><th>Subtype</th></tr><tr><td><code>coupon</code></td><td>others</td></tr></table>
            <table>
              <tr><th>Type</th><th>Value</th><th>Description</th></tr>
              <tr><td>title<br><code>String(32)</code></td><td><strong>(Required)</strong><br>Main title.</td></tr>
              <tr><td>fontColor<br><code>String(8)</code></td><td><strong>(Optional)</strong><br>Colour of the text.<p>Acceptable values: dark, light</p></td></tr>
              <tr><td>expiry<br><code>Long(13)</code></td><td>(Conditional) Expiration date.</td></tr>
              <tr><td><code>transitFare</code><br><code>String(32)</code></td><td><strong>(Optional)</strong> Fare.</td></tr>
              <tr><td>itineraryInformationList<br>Array of <code>Object</code></td><td>(Conditional) Itinerary.</td></tr>
              <tr><td>providerViewLink<br>Object <code>Array(4096)</code></td><td>(Optional) Links.</td></tr>
              <tr><td>membership[]<br><code>String(64)</code></td><td>(Optional) Memberships.</td></tr>
              <tr><td>category<span class="deprecated">(Deprecated)</span><br><code>String(16)</code></td><td>(Optional) Old.</td></tr>
            </table>
            </body></html>
            HTML;

        $parsed = parseSamsungSpecHtml($html, 'fixture');

        self::assertSame(['title', 'fontColor', 'expiry', 'transitFare', 'itineraryInformationList', 'providerViewLink', 'membership[]', 'category'], $parsed['keys']);
        self::assertSame(['category'], $parsed['deprecated']);
        self::assertSame(['required' => true, 'type' => 'string', 'rawType' => 'String(32)', 'maxLength' => 32, 'allowedValues' => null], $parsed['meta']['title']);
        self::assertSame(['dark', 'light'], $parsed['meta']['fontColor']['allowedValues']);
        self::assertFalse($parsed['meta']['fontColor']['required']);
        self::assertSame(['required' => null, 'type' => 'number', 'rawType' => 'Long(13)', 'maxLength' => 13, 'allowedValues' => null], $parsed['meta']['expiry']);
        self::assertSame('string', $parsed['meta']['transitFare']['type']);
        self::assertSame('array', $parsed['meta']['itineraryInformationList']['type']);
        self::assertSame('array', $parsed['meta']['providerViewLink']['type']);
        self::assertSame('string', $parsed['meta']['category']['type']);
    }

    public function testSamsungPageWithoutAttributeTableFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('page layout changed?');

        parseSamsungSpecHtml('<html><body><table><tr><th>Type</th></tr></table></body></html>', 'fixture');
    }

    #[DataProvider('samsungDescriptions')]
    public function testSamsungRequirementAndAllowedValues(string $description, ?bool $required, ?array $values): void
    {
        self::assertSame($required, samsungRequirement($description));
        self::assertSame($values, samsungAllowedValues($description));
    }

    /**
     * @return iterable<array{string, bool|null, list<string>|null}>
     */
    public static function samsungDescriptions(): iterable
    {
        yield ['(Required) Main title.', true, null];
        yield ['(Optional) Colour. Acceptable values: dark, light.', false, ['dark', 'light']];
        yield ['(Optional) Acceptable value: A or B', false, ['A', 'B']];
        yield ['(Conditional) Required if subtype is etickets', null, null];
        yield ['No marker', null, null];
    }
}
