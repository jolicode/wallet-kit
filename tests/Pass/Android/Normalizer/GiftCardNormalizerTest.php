<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardClass;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeRenderEncodingEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GoogleDateTime;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GroupingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LinksModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MessageTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Android\Model\Shared\PassConstraints;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ScreenshotEligibilityEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimationTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TimeInterval;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class GiftCardNormalizerTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testGiftCardPass(): void
    {
        $class = new GiftCardClass(
            id: 'giftcard-class-1',
            issuerName: 'Gift Store',
            reviewStatus: ReviewStatusEnum::APPROVED,
            merchantName: 'Gift Store',
            programLogo: new Image(new ImageUri('https://example.com/logo.png')),
            pinLabel: 'PIN',
            eventNumberLabel: 'Order #',
            allowBarcodeRedemption: true,
            localizedMerchantName: new LocalizedString(new TranslatedString('en', 'Gift Store')),
            cardNumberLabel: 'Card Number',
            hexBackgroundColor: Color::fromHex('#FF6600'),
            heroImage: new Image(new ImageUri('https://example.com/hero.png')),
            enableSmartTap: false,
            securityAnimation: new SecurityAnimation(SecurityAnimationTypeEnum::FOIL_SHIMMER),
            messages: [new Message('Welcome', 'Enjoy your gift card!', 'msg-1', MessageTypeEnum::TEXT)],
            textModulesData: [new TextModuleData('Terms', 'Gift card terms apply', 'terms-1')],
            linksModuleData: new LinksModuleData([new Uri('https://giftstore.com', 'Gift Store', null, 'uri-1')]),
        );

        $object = new GiftCardObject(
            id: 'giftcard-object-1',
            classId: 'giftcard-class-1',
            state: StateEnum::ACTIVE,
            cardNumber: '1234567890',
            pin: '1234',
            balance: new Money('50000000', 'USD'),
            balanceUpdateTime: new GoogleDateTime('2025-06-15T10:30:00Z'),
            eventNumber: 'ORD-001',
            barcode: new Barcode(BarcodeTypeEnum::QR_CODE, 'GIFT1234567890', 'Gift Card', BarcodeRenderEncodingEnum::UTF_8),
            messages: [new Message('Balance Update', 'Your balance was updated', 'msg-1')],
            validTimeInterval: new TimeInterval(new GoogleDateTime('2025-01-01T00:00:00Z'), new GoogleDateTime('2026-01-01T00:00:00Z')),
            heroImage: new Image(new ImageUri('https://example.com/hero.png')),
            groupingInfo: new GroupingInfo('gift-group', 1),
            passConstraints: new PassConstraints(ScreenshotEligibilityEnum::ELIGIBLE),
        );

        $classData = $this->serializer->normalize($class);

        self::assertGoogleConformsTo('GiftCardClass', $classData);
        $objectData = $this->serializer->normalize($object);
        self::assertGoogleConformsTo('GiftCardObject', $objectData);

        self::assertSame('giftcard-class-1', $classData['id']);
        self::assertSame('Gift Store', $classData['issuerName']);
        self::assertSame('APPROVED', $classData['reviewStatus']);
        self::assertSame('Gift Store', $classData['merchantName']);
        self::assertSame('PIN', $classData['pinLabel']);

        self::assertSame('giftcard-object-1', $objectData['id']);
        self::assertSame('giftcard-class-1', $objectData['classId']);
        self::assertSame('ACTIVE', $objectData['state']);
        self::assertSame('1234567890', $objectData['cardNumber']);
        self::assertSame('1234', $objectData['pin']);
        self::assertSame('50000000', $objectData['balance']['micros']);
        self::assertSame('USD', $objectData['balance']['currencyCode']);
        self::assertSame('2025-06-15T10:30:00Z', $objectData['balanceUpdateTime']['date']);
        self::assertSame('QR_CODE', $objectData['barcode']['type']);
    }

    public function testGiftCardClassTemplateInfo(): void
    {
        $class = new GiftCardClass(
            id: 'giftcard-class-tpl',
            issuerName: 'Shop',
            reviewStatus: ReviewStatusEnum::APPROVED,
            classTemplateInfo: new ClassTemplateInfo(),
        );

        $data = $this->serializer->normalize($class);

        self::assertEquals(new \ArrayObject(), $data['classTemplateInfo'], 'an empty object, {} in JSON');
    }
}
