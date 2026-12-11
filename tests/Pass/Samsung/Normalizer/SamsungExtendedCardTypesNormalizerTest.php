<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Samsung\Normalizer;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\CardData;
use Jolicode\WalletKit\Pass\Samsung\Model\Clip\ClipAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalId\DigitalIdAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\GiftCard\GiftCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Localization;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo\PayAsYouGoAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Reservation\ReservationAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\TransitCard\TransitCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\BoardingPass\BoardingPassAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardDataNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Clip\ClipAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Coupon\CouponAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\DigitalId\DigitalIdAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\DigitalKey\DigitalKeyAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\EventTicket\EventTicketAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Generic\GenericAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\GiftCard\GiftCardAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\LocalizationNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Loyalty\LoyaltyAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\PayAsYouGo\PayAsYouGoAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Reservation\ReservationAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\LocationNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungBarcodeNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungImageNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\TransitCard\TransitCardAttributesNormalizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class SamsungExtendedCardTypesNormalizerTest extends TestCase
{
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new Serializer([
            new SamsungImageNormalizer(),
            new SamsungBarcodeNormalizer(),
            new LocationNormalizer(),
            new BoardingPassAttributesNormalizer(),
            new EventTicketAttributesNormalizer(),
            new CouponAttributesNormalizer(),
            new GiftCardAttributesNormalizer(),
            new LoyaltyAttributesNormalizer(),
            new GenericAttributesNormalizer(),
            new DigitalIdAttributesNormalizer(),
            new PayAsYouGoAttributesNormalizer(),
            new DigitalKeyAttributesNormalizer(),
            new ReservationAttributesNormalizer(),
            new TransitCardAttributesNormalizer(),
            new ClipAttributesNormalizer(),
            new LocalizationNormalizer(),
            new CardDataNormalizer(),
            new CardNormalizer(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeCard(CardTypeEnum $type, CardSubTypeEnum $subType, object $attributes, ?CardStateEnum $state = null): array
    {
        $data = $this->serializer->normalize(new Card($type, $subType, [
            new CardData('ref-1', 1700000000000, 1700000000000, 'en', $attributes, state: $state),
        ]));

        self::assertSame($type->value, $data['card']['type']);
        self::assertSame($subType->value, $data['card']['subType']);

        return $data['card']['data'][0];
    }

    public function testDigitalKeyCard(): void
    {
        $cardData = $this->normalizeCard(CardTypeEnum::DIGITAL_KEY, CardSubTypeEnum::HOTELS, new DigitalKeyAttributes(
            title: 'Room 1204',
            issueDate: 1700000000000,
            providerName: 'Example Hotel',
            csInfo: '{"call":"555-123-4567"}',
            holderName: 'Sam Rivera',
            keyId: 'key-1',
            keyStatus: 'ACTIVE',
            keyInfo: '1204',
            expiry: 1700500000000,
            logoImage: new SamsungImage('https://example.com/dark.png', 'https://example.com/light.png'),
            logoText: 'EH',
            bgColor: Color::fromHex('#112233'),
            privacyMode: true,
            preventCapture: false,
            barcode: new SamsungBarcode(SerialTypeEnum::QRCODE, 'KEY-1', PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE, generationType: 'INTERVAL', interval: '30000'),
        ));

        self::assertSame([
            'title' => 'Room 1204',
            'issueDate' => 1700000000000,
            'providerName' => 'Example Hotel',
            'csInfo' => '{"call":"555-123-4567"}',
            'holderName' => 'Sam Rivera',
            'keyId' => 'key-1',
            'keyStatus' => 'ACTIVE',
            'keyInfo' => '1204',
            'expiry' => 1700500000000,
            'logoImage.darkUrl' => 'https://example.com/dark.png',
            'logoImage.lightUrl' => 'https://example.com/light.png',
            'logoText' => 'EH',
            'bgColor' => '#112233',
            'privacyModeYn' => 'Y',
            'preventCaptureYn' => 'N',
            'barcode.serialType' => 'QRCODE',
            'barcode.value' => 'KEY-1',
            'barcode.ptFormat' => 'QRCODE',
            'barcode.ptSubFormat' => 'QR_CODE',
            'barcode.generationType' => 'INTERVAL',
            'barcode.interval' => '30000',
        ], $cardData['attributes']);
    }

    public function testReservationCard(): void
    {
        $cardData = $this->normalizeCard(CardTypeEnum::RESERVATION, CardSubTypeEnum::E_TICKETS, new ReservationAttributes(
            title: 'Samsung Air',
            appLinkLogo: 'https://example.com/applinklogo.png',
            appLinkName: 'Samsung Air',
            appLinkData: 'https://example.com',
            mainImg: 'https://example.com/main.png',
            reservationNumber: 'R123',
            fullName: 'SAMSUNG KIM',
            firstName: 'SAMSUNG',
            lastName: 'KIM',
            phoneNumber: '+821012345678',
            groupingId: 'group-001',
            providerName: 'OO airline',
            startDate: 1735041600000,
            membership: ['membership1', 'membership2'],
            itineraryInformationList: [['vehicleNumber' => 'SE123', 'departure' => ['code' => 'ICN'], 'arrival' => ['code' => 'SFO']]],
            itinerary: 'Seoul(ICN)-San Francisco, CA(SFO)',
            passengerNameRecord: '6DDRZE',
            partySize: '2',
            privacyMode: false,
        ), CardStateEnum::ACTIVE);

        self::assertSame('ACTIVE', $cardData['state']);
        self::assertSame([
            'title' => 'Samsung Air',
            'appLinkLogo' => 'https://example.com/applinklogo.png',
            'appLinkName' => 'Samsung Air',
            'appLinkData' => 'https://example.com',
            'mainImg' => 'https://example.com/main.png',
            'reservationNumber' => 'R123',
            'fullName' => 'SAMSUNG KIM',
            'firstName' => 'SAMSUNG',
            'lastName' => 'KIM',
            'phoneNumber' => '+821012345678',
            'groupingId' => 'group-001',
            'providerName' => 'OO airline',
            'startDate' => 1735041600000,
            'membership' => '["membership1","membership2"]',
            'itineraryInformationList' => [['vehicleNumber' => 'SE123', 'departure' => ['code' => 'ICN'], 'arrival' => ['code' => 'SFO']]],
            'itinerary' => 'Seoul(ICN)-San Francisco, CA(SFO)',
            'passengerNameRecord' => '6DDRZE',
            'partySize' => '2',
            'privacyModeYn' => 'N',
        ], $cardData['attributes']);
    }

    public function testTransitCard(): void
    {
        $cardData = $this->normalizeCard(CardTypeEnum::TRANSIT_CARD, CardSubTypeEnum::OTHERS, new TransitCardAttributes(
            title: 'Samsung Transit Card',
            providerName: 'Metro',
            appLinkLogo: 'https://example.com/logo.png',
            appLinkName: 'Metro',
            appLinkData: 'https://example.com',
            departureName: 'Central',
            arrivalName: 'Airport',
            totalTrips: '10',
            remainingTrips: '7',
            locations: [new Location('Station Rd', 'Central', 37.5, 127.0, '100', 'Welcome')],
            barcode: new SamsungBarcode(
                SerialTypeEnum::QRCODE,
                ptFormat: PtFormatEnum::QRCODE,
                generationType: 'TOTP',
                secretKeyEncoding: 'base16',
                secretKey: '3132',
                totpAlgorithm: 'TOTP_SHA1',
                totpDigits: 6,
                totpPeriodMillis: 30000,
            ),
            balance: '12.50',
        ));

        self::assertSame([
            'title' => 'Samsung Transit Card',
            'providerName' => 'Metro',
            'appLinkLogo' => 'https://example.com/logo.png',
            'appLinkName' => 'Metro',
            'appLinkData' => 'https://example.com',
            'departureName' => 'Central',
            'arrivalName' => 'Airport',
            'totalTrips' => '10',
            'remainingTrips' => '7',
            'locations' => '[{"address":"Station Rd","name":"Central","lat":37.5,"lng":127.0,"geofenceType":"100","message":"Welcome"}]',
            'barcode.serialType' => 'QRCODE',
            'barcode.ptFormat' => 'QRCODE',
            'barcode.generationType' => 'TOTP',
            'barcode.secretKeyEncoding' => 'base16',
            'barcode.secretKey' => '3132',
            'barcode.totpAlgorithm' => 'TOTP_SHA1',
            'barcode.totpDigits' => 6,
            'barcode.totpPeriodMillis' => 30000,
            'balance' => '12.50',
        ], $cardData['attributes']);
    }

    public function testClipCardWithLocalization(): void
    {
        $attributes = new ClipAttributes(
            title: 'Trip to Seoul',
            appLinkLogo: 'https://example.com/logo.png',
            appLinkName: 'Trips',
            appLinkData: 'https://example.com',
            mainImg: 'https://example.com/main.png',
            providerName: 'Trips Inc.',
            startDate: 1735041600000,
            startDateZoneId: 'Asia/Seoul',
            noticeDesc: 'Have a nice trip',
            endDate: 1735675200000,
            endDateZoneId: 'Asia/Seoul',
            country: 'Korea',
            city: 'Seoul',
        );

        $data = $this->serializer->normalize(new Card(CardTypeEnum::CLIP, CardSubTypeEnum::TRIPS, [
            new CardData('ref-clip', 1700000000000, 1700000000000, 'en', $attributes, [
                new Localization('ko', new ClipAttributes(
                    title: '서울 여행',
                    appLinkLogo: 'https://example.com/logo.png',
                    appLinkName: 'Trips',
                    appLinkData: 'https://example.com',
                    mainImg: 'https://example.com/main.png',
                    providerName: 'Trips Inc.',
                    startDate: 1735041600000,
                    startDateZoneId: 'Asia/Seoul',
                    noticeDesc: '즐거운 여행',
                )),
            ]),
        ]));

        self::assertSame('clip', $data['card']['type']);
        self::assertSame('trips', $data['card']['subType']);
        self::assertSame([
            'title' => 'Trip to Seoul',
            'appLinkLogo' => 'https://example.com/logo.png',
            'appLinkName' => 'Trips',
            'appLinkData' => 'https://example.com',
            'mainImg' => 'https://example.com/main.png',
            'providerName' => 'Trips Inc.',
            'startDate' => 1735041600000,
            'startDate.zoneId' => 'Asia/Seoul',
            'noticeDesc' => 'Have a nice trip',
            'endDate' => 1735675200000,
            'endDate.zoneId' => 'Asia/Seoul',
            'country' => 'Korea',
            'city' => 'Seoul',
        ], $data['card']['data'][0]['attributes']);
        self::assertSame('ko', $data['card']['data'][0]['localization'][0]['language']);
        self::assertSame('서울 여행', $data['card']['data'][0]['localization'][0]['attributes']['title']);
        self::assertArrayNotHasKey('state', $data['card']['data'][0]);
    }

    public function testBoardingPassNewAttributes(): void
    {
        $attrs = $this->normalizeCard(CardTypeEnum::BOARDING_PASS, CardSubTypeEnum::TRAINS, new BoardingPassAttributes(
            title: 'Train 42',
            providerName: 'Rail',
            bgColor: Color::fromHex('#000000'),
            appLinkLogo: 'https://example.com/logo.png',
            appLinkName: 'Rail',
            appLinkData: 'https://example.com',
            providerLogo: new SamsungImage('https://example.com/dark.png', 'https://example.com/light.png', 'https://example.com/logo.png'),
            seatNumber: '12A',
            reservationNumber: 'R-1',
            barcode: new SamsungBarcode(SerialTypeEnum::QRCODE, 'B', antiFraudAnimation: true, errorCorrectionLevel: 'M'),
            groupingId: 'g-1',
            coachNumber: 'B4',
            seatFacing: 'Forward',
            departGate: 'A1',
            locations: [new Location('1 Main St', 'HQ', 1.0, 2.0)],
            fontColor: FontColorEnum::LIGHT,
            displayTSAPreCheck: true,
            withInfant: false,
            itineraryInformation: '[]',
        ))['attributes'];

        self::assertSame('https://example.com/logo.png', $attrs['providerLogo']);
        self::assertSame('https://example.com/dark.png', $attrs['providerLogo.darkUrl']);
        self::assertSame('https://example.com/light.png', $attrs['providerLogo.lightUrl']);
        self::assertSame('12A', $attrs['seatNumber']);
        self::assertSame('R-1', $attrs['reservationNumber']);
        self::assertSame('M', $attrs['barcode.errorCorrectionLevel']);
        self::assertSame('Y', $attrs['barcode.antiFraudAnimationYn']);
        self::assertSame('g-1', $attrs['groupingId']);
        self::assertSame('B4', $attrs['coachNumber']);
        self::assertSame('Forward', $attrs['seatFacing']);
        self::assertSame('A1', $attrs['departGate']);
        self::assertSame('[{"address":"1 Main St","name":"HQ","lat":1.0,"lng":2.0}]', $attrs['locations']);
        self::assertSame('light', $attrs['fontColor']);
        self::assertSame('Y', $attrs['displayTSAPreCheckYn']);
        self::assertSame('N', $attrs['withInfantYn']);
        self::assertSame('[]', $attrs['itineraryInformation']);
    }

    public function testEventTicketNewAttributes(): void
    {
        $attrs = $this->normalizeCard(CardTypeEnum::TICKET, CardSubTypeEnum::MOVIES, new EventTicketAttributes(
            title: 'Movie',
            providerName: 'Cinema',
            issueDate: 1,
            reservationNumber: 'R',
            startDate: 2,
            noticeDesc: 'N',
            appLinkLogo: 'L',
            appLinkName: 'A',
            appLinkData: 'D',
            mainImg: 'https://example.com/main.png',
            logoImage: new SamsungImage('https://example.com/dark.png', 'https://example.com/light.png', 'https://example.com/logo.png'),
            eventId: 'evt-1',
            wideImage: 'https://example.com/wide.png',
            classification: 'ONETIME',
            certification: 'R',
            displayRedeemButton: true,
            privacyMode: false,
            blinkColor: Color::fromHex('#00FFFF'),
            selectorId: 'sel1',
        ))['attributes'];

        self::assertSame('https://example.com/main.png', $attrs['mainImg']);
        self::assertSame('https://example.com/logo.png', $attrs['logoImage']);
        self::assertSame('evt-1', $attrs['eventId']);
        self::assertSame('https://example.com/wide.png', $attrs['wideImage']);
        self::assertSame('ONETIME', $attrs['classification']);
        self::assertSame('R', $attrs['certification']);
        self::assertSame('Y', $attrs['displayRedeemButtonYn']);
        self::assertSame('N', $attrs['privacyModeYn']);
        self::assertSame('#00ffff', $attrs['blinkColor']);
        self::assertSame('sel1', $attrs['selectorId']);
    }

    public function testCouponNewAttributes(): void
    {
        $attrs = $this->normalizeCard(CardTypeEnum::COUPON, CardSubTypeEnum::OTHERS, new CouponAttributes(
            title: 'Coupon',
            appLinkLogo: 'L',
            appLinkName: 'A',
            appLinkData: 'D',
            issueDate: 1,
            expiry: 2,
            mainImg: 'https://example.com/main.png',
            editable: false,
            deletable: true,
            displayRedeemButton: false,
            notification: true,
            barcode: new SamsungBarcode(SerialTypeEnum::SHIPPING, 'v1', PtFormatEnum::DUAL_BARCODE, value2: 'v2'),
            redeemDate: 3,
            redeem: true,
            storeInfo: 'Main store',
            lastUpdatedAt: 4,
            redeemUrl: 'https://example.com/redeem',
        ))['attributes'];

        self::assertSame('https://example.com/main.png', $attrs['mainImg']);
        self::assertSame('N', $attrs['editableYn']);
        self::assertSame('Y', $attrs['deletableYn']);
        self::assertSame('N', $attrs['displayRedeemButtonYn']);
        self::assertSame('Y', $attrs['notificationYn']);
        self::assertArrayNotHasKey('preventCaptureYn', $attrs);
        self::assertSame('SHIPPING', $attrs['barcode.serialType']);
        self::assertSame('v2', $attrs['barcode.value2']);
        self::assertSame(3, $attrs['redeemDate']);
        self::assertSame('Y', $attrs['redeemYn']);
        self::assertSame('Main store', $attrs['storeInfo']);
        self::assertSame(4, $attrs['lastUpdatedAt']);
        self::assertSame('https://example.com/redeem', $attrs['redeemUrl']);
    }

    public function testGenericNewAttributes(): void
    {
        $attrs = $this->normalizeCard(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, new GenericAttributes(
            title: 'Generic',
            providerName: 'P',
            startDate: 1,
            noticeDesc: 'N',
            mainImg: 'https://example.com/main.png',
            appLinkLogo: 'L',
            appLinkName: 'A',
            appLinkData: 'D',
            extendedFields: '[{"label":"Gate","value":"A12"}]',
            text1: 'one',
            text12: 'twelve',
            image1: 'https://example.com/i.png',
        ))['attributes'];

        self::assertSame('https://example.com/main.png', $attrs['mainImg']);
        self::assertSame('L', $attrs['appLinkLogo']);
        self::assertSame('[{"label":"Gate","value":"A12"}]', $attrs['extendedFields']);
        self::assertSame('one', $attrs['text1']);
        self::assertSame('twelve', $attrs['text12']);
        self::assertArrayNotHasKey('text2', $attrs);
        self::assertSame('https://example.com/i.png', $attrs['image1']);
    }

    public function testLoyaltyGiftCardPayAsYouGoDigitalIdNewAttributes(): void
    {
        $loyalty = $this->normalizeCard(CardTypeEnum::LOYALTY, CardSubTypeEnum::OTHERS, new LoyaltyAttributes(
            title: 'L', providerName: 'P', appLinkLogo: 'L', appLinkName: 'A', appLinkData: 'D',
            subtitle1: 'Member', level: 'Gold', user: 'Sam', selectorId: 's1',
        ))['attributes'];
        self::assertSame('Member', $loyalty['subtitle1']);
        self::assertSame('Gold', $loyalty['level']);
        self::assertSame('Sam', $loyalty['user']);
        self::assertSame('s1', $loyalty['selectorId']);

        $gift = $this->normalizeCard(CardTypeEnum::GIFT_CARD, CardSubTypeEnum::OTHERS, new GiftCardAttributes(
            title: 'G', providerName: 'P', appLinkLogo: 'L', appLinkName: 'A', appLinkData: 'D',
            eventId: 'e1', orderId: 'o1', subtitle1: 'Gift',
        ))['attributes'];
        self::assertSame('e1', $gift['eventId']);
        self::assertSame('o1', $gift['orderId']);
        self::assertSame('Gift', $gift['subtitle1']);

        $payg = $this->normalizeCard(CardTypeEnum::PAY_AS_YOU_GO, CardSubTypeEnum::EV_CHARGES, new PayAsYouGoAttributes(
            title: 'EV', noticeDesc: 'N', appLinkLogo: 'L', appLinkName: 'A', appLinkData: 'D',
            authentication: 'auth', userVerificationValue: 'uvv', transactions: '[]',
        ))['attributes'];
        self::assertSame('auth', $payg['authentication']);
        self::assertSame('uvv', $payg['userVerificationValue']);
        self::assertSame('[]', $payg['transactions']);
        self::assertSame([], array_filter(array_keys($payg), static fn (string $key): bool => str_starts_with($key, 'barcode')));

        $id = $this->normalizeCard(CardTypeEnum::ID_CARD, CardSubTypeEnum::EMPLOYEES, new DigitalIdAttributes(
            title: 'ID', holderName: 'Sam', identifier: 'X1', issueDate: 1, providerName: 'P', csInfo: '{}',
            placeOfLocation: 'HQ', contacts: '555', logoText: 'P', locations: [new Location('1 Main St', 'HQ', 1.0, 2.0)],
        ))['attributes'];
        self::assertSame('HQ', $id['placeOfLocation']);
        self::assertSame('555', $id['contacts']);
        self::assertSame('P', $id['logoText']);
        self::assertSame('[{"address":"1 Main St","name":"HQ","lat":1.0,"lng":2.0}]', $id['locations']);
    }
}
