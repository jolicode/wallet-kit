<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Samsung;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Clip\ClipAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalId\DigitalIdAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\GiftCard\GiftCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo\PayAsYouGoAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Reservation\ReservationAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\TransitCard\TransitCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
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
        yield 'clip' => [ClipAttributes::class, 'clip'];
        yield 'digitalkey' => [DigitalKeyAttributes::class, 'digitalkey'];
        yield 'reservation' => [ReservationAttributes::class, 'reservation'];
        yield 'transitcard' => [TransitCardAttributes::class, 'transitcard'];
    }

    /**
     * Date details documented per card type: "relativeNotiTime" only on generic cards.
     */
    private static function dateDetails(string $cardType): SamsungDateDetails
    {
        return new SamsungDateDetails(
            zoneId: 'Europe/Paris',
            literalValue: '2026-12-11T20:00:00',
            address: '1 Main St',
            relativeNotiTime: 'generic' === $cardType ? '60' : null,
        );
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('models')]
    public function testFullyPopulatedAttributesConformToCardSpecs(string $class, string $cardType): void
    {
        $attributes = (new ModelPopulator([
            SamsungDateDetails::class => static fn (): SamsungDateDetails => self::dateDetails($cardType),
            SamsungFile::class => static fn (): SamsungFile => new SamsungFile('aGVsbG8=', 'png', 'UNCHANGED'),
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
            mainImg: 'https://example.com/m.png',
            editable: false,
            deletable: true,
            displayRedeemButton: false,
            notification: true,
            barcode: new SamsungBarcode(SerialTypeEnum::BARCODE, 'A', PtFormatEnum::DUAL_BARCODE, PtSubFormatEnum::CODE_128, value2: 'B'),
        ));
        self::assertIsArray($coupon);
        self::assertSamsungConforms('coupon', $coupon, false);
        self::assertSame('B', $coupon['barcode.value2']);

        $transit = $serializer->normalize(new TransitCardAttributes(
            title: 't',
            providerName: 'p',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            barcode: new SamsungBarcode(
                SerialTypeEnum::QRCODE,
                ptFormat: PtFormatEnum::QRCODE,
                ptSubFormat: PtSubFormatEnum::QR_CODE,
                generationType: 'TOTP',
                secretKeyEncoding: 'BASE32',
                secretKey: 'JBSWY3DPEHPK3PXP',
                totpAlgorithm: 'TOTP_SHA1',
                totpDigits: 6,
                totpPeriodMillis: 30000,
            ),
        ));
        self::assertIsArray($transit);
        self::assertSamsungConforms('transitcard', $transit);
        self::assertSame('TOTP', $transit['barcode.generationType']);
        self::assertSame(6, $transit['barcode.totpDigits']);
        self::assertSame(30000, $transit['barcode.totpPeriodMillis']);

        $interval = new SamsungBarcode(SerialTypeEnum::QRCODE, 'v', PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE, interval: '30000');

        $key = $serializer->normalize(new DigitalKeyAttributes(title: 't', issueDate: 1, providerName: 'p', csInfo: '{}', barcode: $interval));
        self::assertIsArray($key);
        self::assertSamsungConforms('digitalkey', $key);
        self::assertSame('30000', $key['barcode.interval']);

        $reservation = $serializer->normalize(new ReservationAttributes(
            title: 't',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            mainImg: 'https://example.com/m.png',
            reservationNumber: 'R1',
            fullName: 'A B',
            firstName: 'A',
            lastName: 'B',
            phoneNumber: '+33100000000',
            barcode: $interval,
        ));
        self::assertIsArray($reservation);
        self::assertSamsungConforms('reservation', $reservation);
        self::assertSame('30000', $reservation['barcode.interval']);

        $ticket = $serializer->normalize(new EventTicketAttributes(
            title: 't',
            providerName: 'p',
            issueDate: 1,
            reservationNumber: 'R1',
            startDate: 2,
            noticeDesc: 'n',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            mainImg: 'https://example.com/m.png',
            logoImage: new SamsungImage('https://example.com/d.png', 'https://example.com/l.png'),
            barcode: new SamsungBarcode(SerialTypeEnum::QRCODE, 'v', PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE, visibleFrom: 1765400000000),
        ));
        self::assertIsArray($ticket);
        self::assertSamsungConforms('ticket', $ticket, false);
        self::assertSame(1765400000000, $ticket['barcode.visibleFrom']);

        $boarding = $serializer->normalize(new SamsungBarcode(SerialTypeEnum::QRCODE, 'v', antiFraudAnimation: true));
        self::assertIsArray($boarding);
        $boarding = SamsungFlatKeys::prefix('barcode', $boarding);
        self::assertSamsungConforms('boardingpass', $boarding, false);
        self::assertSame('Y', $boarding['barcode.antiFraudAnimationYn']);
    }

    public function testArrivalTimeAndGenericRelativeNotificationTime(): void
    {
        $serializer = WalletSerializerFactory::create();

        $reservation = $serializer->normalize(new ReservationAttributes(
            title: 't',
            appLinkLogo: 'https://example.com/l.png',
            appLinkName: 'n',
            appLinkData: 'https://example.com',
            mainImg: 'https://example.com/m.png',
            reservationNumber: 'R1',
            fullName: 'A B',
            firstName: 'A',
            lastName: 'B',
            phoneNumber: '+33100000000',
            arrival: new SamsungDateDetails(zoneId: 'Asia/Seoul', time: 1765400000000),
        ));
        self::assertIsArray($reservation);
        self::assertSamsungConforms('reservation', $reservation);
        self::assertSame(1765400000000, $reservation['arrival.time']);
        self::assertSame('Asia/Seoul', $reservation['arrival.zoneId']);
    }

    /**
     * @return iterable<string, array{object}>
     */
    public static function unsupportedDateDetails(): iterable
    {
        $reservation = static fn (array $details): ReservationAttributes => new ReservationAttributes('t', 'l', 'n', 'd', 'm', 'R1', 'A B', 'A', 'B', '+33', ...$details);

        yield 'time on a reservation start date' => [$reservation(['startDateDetails' => new SamsungDateDetails(time: 1)])];
        yield 'relativeNotiTime on a reservation end date' => [$reservation(['endDateDetails' => new SamsungDateDetails(relativeNotiTime: '60')])];
        yield 'relativeNotiTime on the arrival' => [$reservation(['arrival' => new SamsungDateDetails(relativeNotiTime: '60')])];
        yield 'relativeNotiTime on a ticket' => [new EventTicketAttributes('t', 'p', 1, 'R1', 2, 'n', 'l', 'n', 'd', 'm', new SamsungImage('dark', 'light'), startDateDetails: new SamsungDateDetails(relativeNotiTime: '60'))];
        yield 'time on a generic card' => [new GenericAttributes('t', 'p', 1, 'n', 'm', 'l', 'n', 'd', endDateDetails: new SamsungDateDetails(time: 1))];
    }

    #[DataProvider('unsupportedDateDetails')]
    public function testUnsupportedDateDetailsAreRejected(object $attributes): void
    {
        $this->expectException(InvalidPayloadException::class);

        WalletSerializerFactory::create()->normalize($attributes);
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
