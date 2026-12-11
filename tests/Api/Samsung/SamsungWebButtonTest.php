<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungButtonTracking;
use Jolicode\WalletKit\Api\Samsung\SamsungWebButton;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SamsungWebButtonTest extends TestCase
{
    private static function tracking(): SamsungButtonTracking
    {
        return new SamsungButtonTracking('partner-code', 'https://track.example.com/click?id=1&b=2', 'https://track.example.com/imp');
    }

    public function testTagAttributesHaveEveryRequiredAttribute(): void
    {
        self::assertSame([
            'cardid' => 'card-1',
            'cdata' => 'tok.en',
            'partnercode' => 'partner-code',
            'buttonid' => 'btn-1',
            'rdclickurl' => 'https://track.example.com/click?id=1&b=2',
            'rdimpressionurl' => 'https://track.example.com/imp',
        ], SamsungWebButton::tagAttributes('card-1', 'tok.en', 'btn-1', self::tracking()));
    }

    public function testTagAttributesOptions(): void
    {
        $attributes = SamsungWebButton::tagAttributes('card-1', 'tok', 'btn-1', self::tracking(), [
            'buttontype' => 'btnATSW',
            'inline' => true,
            'locale' => 'fr_FR',
            'showforced' => false,
            'mediatheme' => 'darkonly',
            'target' => '_blank',
        ]);

        self::assertSame('btnATSW', $attributes['buttontype']);
        self::assertSame('true', $attributes['inline']);
        self::assertSame('fr_FR', $attributes['locale']);
        self::assertSame('false', $attributes['showforced']);
        self::assertSame('darkonly', $attributes['mediatheme']);
        self::assertSame('_blank', $attributes['target']);
    }

    public function testNullOptionsAreSkipped(): void
    {
        self::assertArrayNotHasKey('locale', SamsungWebButton::tagAttributes('card-1', 'tok', 'btn-1', self::tracking(), ['locale' => null]));
    }

    public function testAddButtonConfigUsesCamelCase(): void
    {
        self::assertSame([
            'cardId' => 'card-1',
            'cdata' => 'tok',
            'partnerCode' => 'partner-code',
            'targetId' => 'wallet-target',
            'buttonId' => 'btn-1',
            'RDClickUrl' => 'https://track.example.com/click?id=1&b=2',
            'RDImpressionUrl' => 'https://track.example.com/imp',
            'buttonType' => 'qrcode',
            'showForced' => 'true',
            'mediaTheme' => 'inversion',
        ], SamsungWebButton::addButtonConfig('card-1', 'tok', 'btn-1', 'wallet-target', self::tracking(), [
            'buttontype' => 'qrcode',
            'showforced' => true,
            'mediatheme' => 'inversion',
        ]));
    }

    public function testAddButtonConfigRequiresTargetId(): void
    {
        $this->expectException(\ValueError::class);

        SamsungWebButton::addButtonConfig('card-1', 'tok', 'btn-1', '', self::tracking());
    }

    public function testRenderTagEscapesValues(): void
    {
        $html = SamsungWebButton::renderTag('card"1', 'a<b>', "btn'1", self::tracking(), ['locale' => 'en&US']);

        self::assertSame(
            '<samsung:wallet cardid="card&quot;1" cdata="a&lt;b&gt;" partnercode="partner-code" buttonid="btn&apos;1"'
            . ' rdclickurl="https://track.example.com/click?id=1&amp;b=2" rdimpressionurl="https://track.example.com/imp"'
            . ' locale="en&amp;US"></samsung:wallet>',
            $html,
        );
    }

    public function testEmailButton(): void
    {
        self::assertSame([
            'url' => 'https://a.swallet.link/atw/v3/YMtt/card-1#Clip?pdata=ref',
            'imageUrl' => 'https://cdn.example.com/button.png',
            'impressionUrl' => 'https://track.example.com/imp',
        ], SamsungWebButton::emailButton('https://a.swallet.link/atw/v3/YMtt/card-1#Clip?pdata=ref', 'https://cdn.example.com/button.png', self::tracking()));
    }

    public function testEmailButtonRequiresHttps(): void
    {
        $this->expectException(\ValueError::class);

        SamsungWebButton::emailButton('https://a.swallet.link/atw/v3/YMtt/card-1#Clip?pdata=ref', 'http://cdn.example.com/button.png', self::tracking());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'unknown option' => [['color' => 'red']];
        yield 'camelCase option' => [['buttonType' => 'btnSW']];
        yield 'bad button type' => [['buttontype' => 'big']];
        yield 'bad media theme' => [['mediatheme' => 'neon']];
        yield 'non-bool inline' => [['inline' => 'true']];
        yield 'non-bool showforced' => [['showforced' => 1]];
        yield 'empty locale' => [['locale' => '']];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('invalidOptions')]
    public function testInvalidOptionsAreRejected(array $options): void
    {
        $this->expectException(\ValueError::class);

        SamsungWebButton::tagAttributes('card-1', 'tok', 'btn-1', self::tracking(), $options);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function missingRequired(): iterable
    {
        yield 'card ID' => ['', 'tok', 'btn'];
        yield 'cdata' => ['card', '', 'btn'];
        yield 'button ID' => ['card', 'tok', ''];
    }

    #[DataProvider('missingRequired')]
    public function testRequiredAttributesMustNotBeEmpty(string $cardId, string $cdata, string $buttonId): void
    {
        $this->expectException(\ValueError::class);

        SamsungWebButton::tagAttributes($cardId, $cdata, $buttonId, self::tracking());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidTracking(): iterable
    {
        yield 'empty partner code' => [' ', 'https://t.example/c', 'https://t.example/i'];
        yield 'http click URL' => ['p', 'http://t.example/c', 'https://t.example/i'];
        yield 'http impression URL' => ['p', 'https://t.example/c', 'http://t.example/i'];
        yield 'empty impression URL' => ['p', 'https://t.example/c', ''];
        yield 'bare scheme' => ['p', 'https://', 'https://t.example/i'];
    }

    #[DataProvider('invalidTracking')]
    public function testTrackingRequiresPartnerCodeAndHttpsUrls(string $partnerCode, string $click, string $impression): void
    {
        $this->expectException(\ValueError::class);

        new SamsungButtonTracking($partnerCode, $click, $impression);
    }
}
