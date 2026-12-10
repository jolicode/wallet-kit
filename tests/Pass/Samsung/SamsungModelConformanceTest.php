<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Samsung;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalId\DigitalIdAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\GiftCard\GiftCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo\PayAsYouGoAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;
use Jolicode\WalletKit\Tests\Builder\ModelPopulator;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every key the Samsung attribute models can emit must exist in the Card Specifications, as a flat dotted key.
 */
final class SamsungModelConformanceTest extends TestCase
{
    use PayloadAssertTrait;

    /**
     * Keys the models emit that the current Card Specifications pages no longer document.
     * Kept for compatibility; tracked as a follow-up.
     */
    private const array KNOWN_UNDOCUMENTED = [
        'generic' => ['subtitle', 'coverImage', 'blinkColor', 'preventCaptureYn'],
        'payasyougo' => ['barcode'],
    ];

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function models(): iterable
    {
        yield 'boardingpass' => [BoardingPassAttributes::class, 'boardingpass'];
        yield 'ticket' => [EventTicketAttributes::class, 'ticket'];
        yield 'coupon' => [CouponAttributes::class, 'coupon'];
        yield 'giftcard' => [GiftCardAttributes::class, 'giftcard'];
        yield 'loyalty' => [LoyaltyAttributes::class, 'loyalty'];
        yield 'generic' => [GenericAttributes::class, 'generic'];
        yield 'idcard' => [DigitalIdAttributes::class, 'idcard'];
        yield 'payasyougo' => [PayAsYouGoAttributes::class, 'payasyougo'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('models')]
    public function testFullyPopulatedAttributesConformToCardSpecs(string $class, string $cardType): void
    {
        $attributes = (new ModelPopulator([
            // pin / value2 / interval / generationType are card-type specific; see the dedicated tests below.
            SamsungBarcode::class => static fn (): SamsungBarcode => new SamsungBarcode(
                serialType: SerialTypeEnum::QRCODE,
                value: 'v',
                ptFormat: PtFormatEnum::QRCODE,
                ptSubFormat: PtSubFormatEnum::QR_CODE,
                errorCorrectionLevel: 'M',
            ),
            Location::class => static fn (): Location => new Location('1 Main St', 'Main store', 48.85, 2.35),
        ]))->populate($class);
        $data = WalletSerializerFactory::create()->normalize($attributes);

        self::assertIsArray($data);
        foreach (self::KNOWN_UNDOCUMENTED[$cardType] ?? [] as $prefix) {
            foreach (array_keys($data) as $key) {
                if ($key === $prefix || str_starts_with($key, $prefix . '.')) {
                    unset($data[$key]);
                }
            }
        }
        self::assertSamsungConforms($cardType, $data, false);
    }

    public function testCardSpecificBarcodeKeys(): void
    {
        $serializer = WalletSerializerFactory::create();

        $gift = $serializer->normalize(new GiftCardAttributes(
            title: 't',
            providerName: 'p',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            barcode: new SamsungBarcode(SerialTypeEnum::BARCODE, '4111', PtFormatEnum::BARCODE_PIN, PtSubFormatEnum::CODE_128, pin: '1234'),
        ));
        self::assertIsArray($gift);
        self::assertSamsungConforms('giftcard', $gift);
        self::assertSame('1234', $gift['barcode.pin']);
        self::assertSame('BARCODEPIN', $gift['barcode.ptFormat']);

        $coupon = $serializer->normalize(new CouponAttributes(
            title: 't',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            issueDate: 1,
            expiry: 2,
            barcode: new SamsungBarcode(SerialTypeEnum::BARCODE, 'A', PtFormatEnum::DUAL_BARCODE, PtSubFormatEnum::CODE_128, value2: 'B'),
        ));
        self::assertIsArray($coupon);
        self::assertSamsungConforms('coupon', $coupon, false);
        self::assertSame('B', $coupon['barcode.value2']);
    }

    public function testLocationsAreAJsonStringWithinLimits(): void
    {
        $serializer = WalletSerializerFactory::create();
        $make = static fn (int $count): LoyaltyAttributes => new LoyaltyAttributes(
            title: 't',
            providerName: 'p',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            locations: array_fill(0, $count, new Location('1 Main St', 'Store', 48.85, 2.35)),
        );

        $data = $serializer->normalize($make(2));
        self::assertIsArray($data);
        self::assertIsString($data['locations']);
        self::assertSame(
            [['address' => '1 Main St', 'name' => 'Store', 'lat' => 48.85, 'lng' => 2.35], ['address' => '1 Main St', 'name' => 'Store', 'lat' => 48.85, 'lng' => 2.35]],
            json_decode($data['locations'], true),
        );

        $this->expectException(InvalidPayloadException::class);
        $serializer->normalize($make(11));
    }

    public function testLocationsLongerThan1024CharactersAreRejected(): void
    {
        $this->expectException(InvalidPayloadException::class);

        WalletSerializerFactory::create()->normalize(new LoyaltyAttributes(
            title: 't',
            providerName: 'p',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            locations: array_fill(0, 5, new Location(str_repeat('a', 200), 'Store')),
        ));
    }
}
