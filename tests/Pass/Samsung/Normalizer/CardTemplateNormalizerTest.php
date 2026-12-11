<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Samsung\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\AuxiliaryPresetEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateLayout;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\HeaderPresetEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutAuxiliary;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutEntry;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutHeader;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutPrimary;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\PrimaryPresetEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class CardTemplateNormalizerTest extends TestCase
{
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testRoundTripWithLayout(): void
    {
        $template = new CardTemplate(
            title: 'Boarding pass',
            countryCode: 'FR',
            cardType: CardTypeEnum::BOARDING_PASS,
            subType: CardSubTypeEnum::AIRLINES,
            designType: 'Generic 01',
            prtnrAppPckgName: 'com.example.app',
            saveInServerYn: true,
            preventCaptureYn: false,
            prtnrCardData: 'https://partner.example.com/cards',
            prtnrCardState: 'https://partner.example.com/cards/state',
            state: CardTemplateStateEnum::VERIFYING,
            layout: new CardTemplateLayout(
                new LayoutHeader(HeaderPresetEnum::LOGO, [new LayoutEntry('logo', 'logoImage')]),
                new LayoutPrimary(PrimaryPresetEnum::THREE_FIELDS, [
                    new LayoutEntry('field1', 'departCode'),
                    new LayoutEntry('field2', 'arriveCode'),
                    new LayoutEntry('field3', 'seatNumber'),
                ], useBoardingTime: true),
                new LayoutAuxiliary(AuxiliaryPresetEnum::TWO_FIELDS, [
                    new LayoutEntry('field1', 'gate'),
                    new LayoutEntry('field2', 'boardingGroup'),
                ]),
            ),
        );

        $normalized = $this->serializer->normalize($template);

        self::assertIsArray($normalized);
        self::assertSame([
            'header' => ['preset' => 'logo', 'entries' => [['entryName' => 'logo', 'entryKey' => 'logoImage']]],
            'primary' => [
                'preset' => 'threeFields',
                'entries' => [
                    ['entryName' => 'field1', 'entryKey' => 'departCode'],
                    ['entryName' => 'field2', 'entryKey' => 'arriveCode'],
                    ['entryName' => 'field3', 'entryKey' => 'seatNumber'],
                ],
                'useBoardingTime' => true,
            ],
            'auxiliary' => [
                'preset' => 'twoFields',
                'entries' => [
                    ['entryName' => 'field1', 'entryKey' => 'gate'],
                    ['entryName' => 'field2', 'entryKey' => 'boardingGroup'],
                ],
            ],
        ], $normalized['cardTemplate']['layout']);
        self::assertSame('VERIFYING', $normalized['cardTemplate']['state']);
        self::assertSame('N', $normalized['cardTemplate']['preventCaptureYn']);
        self::assertArrayNotHasKey('templateRefId', $normalized['cardTemplate']);
        self::assertArrayNotHasKey('prtnrId', $normalized['cardTemplate']);
        self::assertArrayNotHasKey('cardId', $normalized['cardTemplate']);

        self::assertEquals($template, $this->serializer->denormalize($normalized, CardTemplate::class));
    }

    public function testDenormalizesGetCardTemplateResponse(): void
    {
        $response = json_decode(<<<'JSON'
            {
              "cardId": "3hdpejr6qi380",
              "title": "Coupon",
              "countryCode": "US",
              "cardType": "coupon",
              "subType": "others",
              "designType": "Generic 01",
              "provisioningType": "RegularCard",
              "useMoreServiceYn": "N",
              "state": "ACTIVE",
              "saveInServerYn": "Y",
              "prtnrCardData": "https://partner.example.com/cards",
              "layout": {
                "header": {"preset": "logoText", "entries": [{"entryName": "logo", "entryKey": "logoImage"}, {"entryName": "text", "entryKey": "providerName"}]},
                "primary": {"preset": "textOnly", "entries": [{"entryName": "title", "entryKey": "title"}]},
                "auxiliary": {"entries": []}
              }
            }
            JSON, true);

        $template = $this->serializer->denormalize($response, CardTemplate::class);

        self::assertSame('Coupon', $template->title);
        self::assertSame(CardTypeEnum::COUPON, $template->cardType);
        self::assertSame(CardTemplateStateEnum::ACTIVE, $template->state);
        self::assertTrue($template->saveInServerYn);
        self::assertSame('https://partner.example.com/cards', $template->prtnrCardData);
        self::assertNotNull($template->layout);
        self::assertSame(HeaderPresetEnum::LOGO_TEXT, $template->layout->header->preset);
        self::assertCount(2, $template->layout->header->entries);
        self::assertSame(PrimaryPresetEnum::TEXT_ONLY, $template->layout->primary->preset);
        self::assertNull($template->layout->primary->useBoardingTime);
        self::assertNull($template->layout->auxiliary->preset);

        // Response-only keys are not sent back.
        $normalized = $this->serializer->normalize($template);
        self::assertIsArray($normalized);
        self::assertArrayNotHasKey('cardId', $normalized['cardTemplate']);
        self::assertArrayNotHasKey('provisioningType', $normalized['cardTemplate']);
    }

    public function testLegacyTemplateRefIdIsIgnored(): void
    {
        $template = $this->serializer->denormalize(['cardTemplate' => ['templateRefId' => '1', 'title' => 'T']], CardTemplate::class);

        self::assertSame(['cardTemplate' => ['title' => 'T']], $this->serializer->normalize($template));
    }

    public function testLayoutWithoutPresetIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->serializer->denormalize(['layout' => ['header' => ['entries' => []], 'primary' => ['preset' => 'textOnly']]], CardTemplate::class);
    }
}
