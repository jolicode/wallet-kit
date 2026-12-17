<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\Generic\GenericWalletBuilder;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Exception\MissingRequiredFieldException;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * Builder output for Samsung Wallet, checked against the Card Specifications (required keys included).
 */
final class SamsungBuilderPayloadTest extends TestCase
{
    use PayloadAssertTrait;

    private const string LOGO = 'https://example.com/logo.png';

    private const string MAIN_IMG = 'https://example.com/main.png';

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private function context(?string $providerName = 'Example Provider'): WalletPlatformContext
    {
        return (new WalletPlatformContext())->withSamsung(
            refId: 'ref-1',
            appLinkLogo: self::LOGO,
            appLinkName: 'Example App',
            appLinkData: 'https://example.com/app',
            providerName: $providerName,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Card $card, string $cardType): array
    {
        $json = $this->serializer->normalize($card);
        self::assertIsArray($json);
        $attributes = $json['card']['data'][0]['attributes'];
        self::assertSamsungConforms($cardType, $attributes);

        return $attributes;
    }

    private function flight(WalletPlatformContext $ctx): \Jolicode\WalletKit\Builder\Flight\FlightWalletBuilder
    {
        return WalletPass::flight(
            $ctx,
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC123'),
            new FlightHeader(carrier: new FlightCarrier(carrierIataCode: 'ZZ'), flightNumber: '101'),
            new AirportInfo(airportIataCode: 'SFO', airportNameOverride: new LocalizedString(new TranslatedString('en', 'San Francisco')), terminal: '2', gate: 'A1'),
            new AirportInfo(airportIataCode: 'LAX', airportNameOverride: new LocalizedString(new TranslatedString('en', 'Los Angeles')), terminal: '4', gate: 'B9'),
        )
            ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-07-01 10:30', new \DateTimeZone('America/Los_Angeles')))
            ->withArrivalDateTime(new \DateTimeImmutable('2026-07-01 11:55', new \DateTimeZone('America/Los_Angeles')));
    }

    public function testGiftCardMapsCardNumberPinAndTitle(): void
    {
        $built = WalletPass::giftCard($this->context(), '6034932523842700')
            ->withPin('1234')
            ->withForegroundColor(Color::fromHex('#ffffff'))
            ->build();

        $attrs = $this->attributes($built->samsung(), 'giftcard');
        self::assertSame('6034932523842700', $attrs['barcode.value']);
        self::assertSame('1234', $attrs['barcode.pin']);
        self::assertArrayNotHasKey('amount', $attrs);
        self::assertSame('Example Provider', $attrs['title']);
        self::assertSame('Example Provider', $attrs['providerName']);
        self::assertSame('light', $attrs['fontColor']);
    }

    public function testGiftCardKeepsAppleBarcodeAndAddsPin(): void
    {
        $built = WalletPass::giftCard($this->context(), '6034')
            ->withPin('9999')
            ->addAppleBarcode(new Barcode(null, BarcodeFormatEnum::CODE_128, '6034', 'iso-8859-1'))
            ->build();

        $attrs = $this->attributes($built->samsung(), 'giftcard');
        self::assertSame('BARCODE', $attrs['barcode.serialType']);
        self::assertSame('CODE_128', $attrs['barcode.ptSubFormat']);
        self::assertSame('9999', $attrs['barcode.pin']);
    }

    public function testProviderNameFallsBackToAppleOrganization(): void
    {
        $ctx = $this->context(null)->withApple('T', 'pass.x', 'SN', 'Apple Org', 'Apple description');

        $attrs = $this->attributes(WalletPass::giftCard($ctx, '1')->build()->samsung(), 'giftcard');
        self::assertSame('Apple Org', $attrs['providerName']);
    }

    public function testMissingProviderNameThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('providerName');

        WalletPass::giftCard($this->context(null), '1')->build()->samsung();
    }

    public function testMissingAppLinkThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('appLinkLogo');

        WalletPass::giftCard((new WalletPlatformContext())->withSamsung(refId: 'r', providerName: 'P'), '1')->build()->samsung();
    }

    public function testBarcodeMappingSetsPresentationFormats(): void
    {
        $cases = [
            [BarcodeFormatEnum::QR, 'QRCODE', 'QRCODE', 'QR_CODE'],
            [BarcodeFormatEnum::PDF417, 'BARCODE', 'BARCODE', 'PDF_417'],
            [BarcodeFormatEnum::AZTEC, 'BARCODE', 'BARCODE', 'AZTEC'],
            [BarcodeFormatEnum::CODE_128, 'BARCODE', 'BARCODE', 'CODE_128'],
            [BarcodeFormatEnum::CODE_39, 'BARCODE', 'BARCODE', 'CODE_39'],
            [BarcodeFormatEnum::CODABAR, 'BARCODE', 'BARCODE', 'CODABAR'],
            [BarcodeFormatEnum::EAN_13, 'BARCODE', 'BARCODE', 'EAN_13'],
            [BarcodeFormatEnum::I2OF5, 'BARCODE', 'BARCODE', 'ITF'],
        ];

        foreach ($cases as [$format, $serialType, $ptFormat, $ptSubFormat]) {
            $built = WalletPass::loyalty($this->context(), 'Rewards')
                ->addAppleBarcode(new Barcode(null, $format, 'M', 'iso-8859-1'))
                ->build();
            $attrs = $this->attributes($built->samsung(), 'loyalty');
            self::assertSame($serialType, $attrs['barcode.serialType'], $format->value);
            self::assertSame($ptFormat, $attrs['barcode.ptFormat'], $format->value);
            self::assertSame($ptSubFormat, $attrs['barcode.ptSubFormat'], $format->value);
        }
    }

    public function testEventTicketFallsBackToAQrCodeForAFormatItDoesNotRender(): void
    {
        $built = $this->eventTicket()
            ->addAppleBarcode(new Barcode(null, BarcodeFormatEnum::PDF417, 'T-1', 'iso-8859-1'))
            ->build();

        $attrs = $this->attributes($built->samsung(), 'ticket');
        self::assertSame('QRCODE', $attrs['barcode.serialType']);
        self::assertSame('QRCODE', $attrs['barcode.ptFormat']);
        self::assertSame('QR_CODE', $attrs['barcode.ptSubFormat']);
        self::assertSame('T-1', $attrs['barcode.value']);
    }

    public function testBoardingPassKeepsPdf417(): void
    {
        $built = $this->flight($this->context())
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(seatNumber: '14A', seatClass: 'Economy'))
            ->withSamsungLogo(self::LOGO)
            ->addAppleBarcode(new Barcode(null, BarcodeFormatEnum::PDF417, 'M1LEE/PAT', 'iso-8859-1'))
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame('PDF_417', $attrs['barcode.ptSubFormat']);
    }

    public function testEventTicketMapsSeatGateAndVenue(): void
    {
        $built = $this->eventTicket()
            ->withSeat('12', 'K', '104', 'North gate')
            ->withVenue('Main Hall', '1 Music Street, Paris')
            ->build();

        $attrs = $this->attributes($built->samsung(), 'ticket');
        self::assertSame('Section 104, Row K, Seat 12', $attrs['seatNumber']);
        self::assertSame('North gate', $attrs['entrance']);
        self::assertSame([['address' => '1 Music Street, Paris', 'name' => 'Main Hall']], json_decode($attrs['locations'], true));
    }

    public function testGiftCardBalanceReachesSamsung(): void
    {
        $built = WalletPass::giftCard($this->context(), '6034932523842700')
            ->withBalanceMicros(12_500_000, 'EUR')
            ->build();

        self::assertSame('12.5 EUR', $this->attributes($built->samsung(), 'giftcard')['balance']);
    }

    public function testLoyaltyPointsReachSamsung(): void
    {
        $built = WalletPass::loyalty($this->context(), 'Rewards')
            ->withPoints('Points', 120)
            ->build();

        self::assertSame('120', $this->attributes($built->samsung(), 'loyalty')['balance']);
    }

    public function testLoyaltyMapsAccount(): void
    {
        $built = WalletPass::loyalty($this->context(), 'Rewards')
            ->withAccount('Jane Doe', 'ACC-9')
            ->withProgramLogo(self::LOGO)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'loyalty');
        self::assertSame('Rewards', $attrs['title']);
        self::assertSame('Jane Doe', $attrs['user']);
        self::assertSame('ACC-9', $attrs['barcode.value']);
        self::assertSame('SERIALNUMBER', $attrs['barcode.serialType']);
        self::assertSame(self::LOGO, $attrs['logoImage']);
    }

    public function testEventTicketMapsSchedule(): void
    {
        $start = new \DateTimeImmutable('2026-07-20T20:00:00+02:00');
        $end = new \DateTimeImmutable('2026-07-20T23:00:00+02:00');

        $built = WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withEventDateTime($start, $end)
            ->withTicketNumber('T-1')
            ->withTicketHolderName('Alex')
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungLogo(self::LOGO)
            ->withSamsungNotice('Doors open at 19:00')
            ->build();

        $attrs = $this->attributes($built->samsung(), 'ticket');
        self::assertSame($start->getTimestamp() * 1000, $attrs['startDate']);
        self::assertSame($end->getTimestamp() * 1000, $attrs['endDate']);
        self::assertSame('T-1', $attrs['reservationNumber']);
        self::assertSame('Doors open at 19:00', $attrs['noticeDesc']);
        self::assertSame(self::LOGO, $attrs['logoImage.darkUrl']);
    }

    public function testEventTicketStartFallsBackToValidity(): void
    {
        $built = WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withGoogleValidityWindow('2026-07-20T20:00:00Z', '2026-07-21T00:00:00Z')
            ->withTicketNumber('T-1')
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungLogo(self::LOGO)
            ->withSamsungNotice('Notice')
            ->build();

        $attrs = $this->attributes($built->samsung(), 'ticket');
        self::assertSame(strtotime('2026-07-20T20:00:00Z') * 1000, $attrs['startDate']);
        self::assertSame(strtotime('2026-07-21T00:00:00Z') * 1000, $attrs['endDate']);
    }

    public function testEventTicketWithoutReservationNumberThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('reservationNumber');

        WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withEventDateTime(new \DateTimeImmutable('2026-07-20T20:00:00Z'))
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungLogo(self::LOGO)
            ->withSamsungNotice('Notice')
            ->build()->samsung();
    }

    public function testEventTicketWithoutStartThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('startDate');

        WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withTicketNumber('T-1')
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungLogo(self::LOGO)
            ->withSamsungNotice('Notice')
            ->build()->samsung();
    }

    public function testEventTicketIssueDateAndSubType(): void
    {
        $issued = new \DateTimeImmutable('2026-05-01T09:00:00+02:00');

        $built = $this->eventTicket()
            ->withIssueDate($issued)
            ->withSamsungSubType(CardSubTypeEnum::SPORTS)
            ->build();

        $card = $built->samsung();
        self::assertSame(CardSubTypeEnum::SPORTS, $card->subType);
        $attrs = $this->attributes($card, 'ticket');
        self::assertSame($issued->getTimestamp() * 1000, $attrs['issueDate']);
    }

    public function testEventTicketIssueDateFallsBackToValidityStart(): void
    {
        $built = $this->eventTicket()
            ->withGoogleValidityWindow('2026-04-01T00:00:00Z', null)
            ->build();

        $card = $built->samsung();
        self::assertSame(CardSubTypeEnum::PERFORMANCES, $card->subType);
        self::assertSame(strtotime('2026-04-01T00:00:00Z') * 1000, $this->attributes($card, 'ticket')['issueDate']);
    }

    public function testEventTicketRejectsNonTicketSubType(): void
    {
        $this->expectException(InvalidPayloadException::class);

        $this->eventTicket()->withSamsungSubType(CardSubTypeEnum::AIRLINES);
    }

    public function testEventTicketWithoutLogoThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('logoImage');

        $this->eventTicket()->withSamsungLogo(null)->build()->samsung();
    }

    private function eventTicket(): \Jolicode\WalletKit\Builder\EventTicket\EventTicketWalletBuilder
    {
        return WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withEventDateTime(new \DateTimeImmutable('2026-07-20T20:00:00+02:00'))
            ->withTicketNumber('T-1')
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungLogo(self::LOGO)
            ->withSamsungNotice('Notice');
    }

    public function testCouponHasRequiredFlagsAndValidityExpiry(): void
    {
        $built = WalletPass::offer($this->context(), 'Summer sale', 'Shop', RedemptionChannelEnum::BOTH)
            ->withGoogleValidityWindow('2026-06-01T00:00:00Z', '2026-09-01T00:00:00Z')
            ->withSamsungMainImage(self::MAIN_IMG)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'coupon');
        self::assertSame(strtotime('2026-09-01T00:00:00Z') * 1000, $attrs['expiry']);
        self::assertSame('N', $attrs['editableYn']);
        self::assertSame('Y', $attrs['deletableYn']);
        self::assertContains($attrs['displayRedeemButtonYn'], ['Y', 'N']);
        self::assertContains($attrs['notificationYn'], ['Y', 'N']);
    }

    public function testCouponWithoutExpiryThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('expiry');

        WalletPass::offer($this->context(), 'Summer sale', 'Shop', RedemptionChannelEnum::BOTH)
            ->withSamsungMainImage(self::MAIN_IMG)
            ->build()->samsung();
    }

    public function testFlightMapsSeatingAndAirports(): void
    {
        $built = $this->flight($this->context())
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(boardingGroup: 'B', seatNumber: '14A', seatClass: 'Economy', sequenceNumber: '42'))
            ->withSamsungLogo(self::LOGO)
            ->withForegroundColor(Color::fromHex('#000000'))
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame('14A', $attrs['seatNumber']);
        self::assertSame('Economy', $attrs['seatClass']);
        self::assertSame('B', $attrs['boardingGroup']);
        self::assertSame('42', $attrs['boardingSeqNo']);
        self::assertSame('San Francisco', $attrs['departName']);
        self::assertSame('Los Angeles', $attrs['arriveName']);
        self::assertSame('A1', $attrs['departGate']);
        self::assertSame('B9', $attrs['arriveGate']);
        self::assertSame('ABC123', $attrs['reservationNumber']);
        self::assertSame(self::LOGO, $attrs['providerLogo.lightUrl']);
        self::assertSame('dark', $attrs['fontColor']);
        self::assertArrayNotHasKey('gate', $attrs);
    }

    public function testFlightMapsDatesWithUtcOffsets(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $newYork = new \DateTimeZone('America/New_York');
        $departure = new \DateTimeImmutable('2026-07-01 10:30', $paris);
        $arrival = new \DateTimeImmutable('2026-07-01 13:05', $newYork);
        $boarding = new \DateTimeImmutable('2026-07-01 09:50', $paris);
        $gateClosing = new \DateTimeImmutable('2026-07-01 10:10', $paris);

        $built = $this->flight($this->context())
            ->withLocalScheduledDepartureDateTime($departure)
            ->withArrivalDateTime($arrival)
            ->withBoardingDateTime($boarding)
            ->withGateClosingDateTime($gateClosing)
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(seatNumber: '14A', seatClass: 'Economy'))
            ->withSamsungLogo(self::LOGO)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame($departure->getTimestamp() * 1000, $attrs['estimatedOrActualStartDate']);
        self::assertSame('UTC+02:00', $attrs['estimatedOrActualStartDate.utcOffset']);
        self::assertSame($arrival->getTimestamp() * 1000, $attrs['estimatedOrActualEndDate']);
        self::assertSame('UTC-04:00', $attrs['estimatedOrActualEndDate.utcOffset']);
        self::assertSame($boarding->getTimestamp() * 1000, $attrs['boardingTime']);
        self::assertSame('UTC+02:00', $attrs['boardingTime.utcOffset']);
        self::assertSame($gateClosing->getTimestamp() * 1000, $attrs['gateClosingTime']);
        self::assertSame('UTC+02:00', $attrs['gateClosingTime.utcOffset']);
    }

    public function testFlightDepartureFallsBackToValidityStart(): void
    {
        $built = $this->flight($this->context())
            ->withLocalScheduledDepartureDateTime(null)
            ->withArrivalDateTime(null)
            ->withGoogleValidityWindow('2026-07-01T10:30:00+09:00', '2026-07-01T14:00:00+09:00')
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(seatNumber: '14A', seatClass: 'Economy'))
            ->withSamsungLogo(self::LOGO)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame(strtotime('2026-07-01T10:30:00+09:00') * 1000, $attrs['estimatedOrActualStartDate']);
        self::assertSame('UTC+09:00', $attrs['estimatedOrActualStartDate.utcOffset']);
        self::assertSame(strtotime('2026-07-01T14:00:00+09:00') * 1000, $attrs['estimatedOrActualEndDate'], 'the arrival falls back to the validity end');
        self::assertArrayNotHasKey('boardingTime.utcOffset', $attrs);
    }

    public function testFlightWithoutDepartureThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('estimatedOrActualStartDate');

        $this->flight($this->context())
            ->withLocalScheduledDepartureDateTime(null)
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(seatNumber: '14A', seatClass: 'Economy'))
            ->withSamsungLogo(self::LOGO)
            ->build()->samsung();
    }

    public function testFlightUsesTheCarrierCodeInTheFlightCode(): void
    {
        $built = WalletPass::flight(
            $this->context(),
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC123'),
            new FlightHeader(carrier: new FlightCarrier(carrierIataCode: 'AF'), flightNumber: '412'),
            new AirportInfo(airportIataCode: 'CDG', terminal: '2E'),
            new AirportInfo(airportIataCode: 'JFK'),
        )
            ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-07-01T10:30:00+02:00'))
            ->withArrivalDateTime(new \DateTimeImmutable('2026-07-01T12:45:00-04:00'))
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(seatNumber: '14A', seatClass: 'Economy'))
            ->withSamsungLogo(self::LOGO)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame('Flight AF412', $attrs['title']);
        self::assertSame('AF412', $attrs['vehicleNumber']);
    }

    public function testFlightWithoutDepartureTerminalThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('departTerminal');

        WalletPass::flight(
            $this->context(),
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC123'),
            new FlightHeader(carrier: new FlightCarrier(carrierIataCode: 'AF'), flightNumber: '412'),
            new AirportInfo(airportIataCode: 'CDG'),
            new AirportInfo(airportIataCode: 'JFK'),
        )
            ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-07-01T10:30:00+02:00'))
            ->withArrivalDateTime(new \DateTimeImmutable('2026-07-01T12:45:00-04:00'))
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(seatNumber: '14A', seatClass: 'Economy'))
            ->withSamsungLogo(self::LOGO)
            ->build()->samsung();
    }

    public function testFlightWithoutSeatThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('seatNumber');

        $this->flight($this->context())->withSamsungLogo(self::LOGO)->build()->samsung();
    }

    public function testTransitMapsTitleRouteSeatAndLogo(): void
    {
        $built = WalletPass::transit($this->context(), TransitTypeEnum::RAIL, TripTypeEnum::ONE_WAY)
            ->withTitle('Paris → Lyon')
            ->withRoute('Paris Gare de Lyon', 'Lyon Part-Dieu')
            ->withSeatNumber('12')
            ->withTicketNumber('TGV-1')
            ->withLogo(self::LOGO)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame('Paris → Lyon', $attrs['title']);
        self::assertSame('Paris Gare de Lyon', $attrs['departName']);
        self::assertSame('Lyon Part-Dieu', $attrs['arriveName']);
        self::assertSame('12', $attrs['seatNumber']);
        self::assertSame(self::LOGO, $attrs['providerLogo']);
        self::assertArrayNotHasKey('estimatedOrActualStartDate', $attrs);
    }

    public function testTransitMapsDatesWithUtcOffsets(): void
    {
        $tokyo = new \DateTimeZone('Asia/Tokyo');
        $departure = new \DateTimeImmutable('2026-03-10 08:00', $tokyo);
        $arrival = new \DateTimeImmutable('2026-03-10 10:15', $tokyo);
        $boarding = new \DateTimeImmutable('2026-03-10 07:45', $tokyo);

        $built = WalletPass::transit($this->context(), TransitTypeEnum::RAIL, TripTypeEnum::ONE_WAY)
            ->withRoute('Tokyo', 'Osaka')
            ->withSeatNumber('5D')
            ->withTicketNumber('SHK-1')
            ->withLogo(self::LOGO)
            ->withDepartureDateTime($departure)
            ->withArrivalDateTime($arrival)
            ->withBoardingDateTime($boarding)
            ->build();

        $attrs = $this->attributes($built->samsung(), 'boardingpass');
        self::assertSame($departure->getTimestamp() * 1000, $attrs['estimatedOrActualStartDate']);
        self::assertSame('UTC+09:00', $attrs['estimatedOrActualStartDate.utcOffset']);
        self::assertSame($arrival->getTimestamp() * 1000, $attrs['estimatedOrActualEndDate']);
        self::assertSame('UTC+09:00', $attrs['estimatedOrActualEndDate.utcOffset']);
        self::assertSame($boarding->getTimestamp() * 1000, $attrs['boardingTime']);
        self::assertSame('UTC+09:00', $attrs['boardingTime.utcOffset']);
    }

    /**
     * @param \Closure(GenericWalletBuilder): GenericWalletBuilder $configure
     */
    #[DataProvider('cardStateProvider')]
    public function testCardStateMapping(\Closure $configure, ?CardStateEnum $expected): void
    {
        $builder = WalletPass::generic($this->context())
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungNotice('Notice');

        $card = $configure($builder)->build()->samsung();
        self::assertSame($expected, $card->data[0]->state);

        $json = $this->serializer->normalize($card);
        self::assertIsArray($json);
        if (null === $expected) {
            self::assertArrayNotHasKey('state', $json['card']['data'][0]);
        } else {
            self::assertSame($expected->value, $json['card']['data'][0]['state']);
        }
    }

    /**
     * @return iterable<string, array{\Closure(GenericWalletBuilder): GenericWalletBuilder, ?CardStateEnum}>
     */
    public static function cardStateProvider(): iterable
    {
        yield 'nothing set' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b, null];
        yield 'google completed' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withGoogleObjectState(StateEnum::COMPLETED), CardStateEnum::REDEEMED];
        yield 'google expired' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withGoogleObjectState(StateEnum::EXPIRED), CardStateEnum::EXPIRED];
        yield 'google inactive' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withGoogleObjectState(StateEnum::INACTIVE), CardStateEnum::CANCELED];
        yield 'google active' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withGoogleObjectState(StateEnum::ACTIVE), null];
        yield 'google state wins over apple voided' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withAppleExpiration(null, true)->withGoogleObjectState(StateEnum::ACTIVE), null];
        yield 'apple voided' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withAppleExpiration(null, true), CardStateEnum::CANCELED];
        yield 'apple expired' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withAppleExpiration('2020-01-01T00:00:00Z'), CardStateEnum::EXPIRED];
        yield 'apple expiration in the future' => [static fn (GenericWalletBuilder $b): GenericWalletBuilder => $b->withAppleExpiration('2999-01-01T00:00:00Z'), null];
    }

    public function testGenericWithoutAppLinksOmitsThem(): void
    {
        $built = WalletPass::generic((new WalletPlatformContext())->withSamsung(refId: 'ref-1', providerName: 'P'))
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungNotice('Notice')
            ->build();

        $attrs = $this->attributes($built->samsung(), 'generic');
        self::assertArrayNotHasKey('appLinkLogo', $attrs);
        self::assertArrayNotHasKey('appLinkName', $attrs);
        self::assertArrayNotHasKey('appLinkData', $attrs);
    }

    public function testGenericUsesValidityStartAndNotice(): void
    {
        $built = WalletPass::generic($this->context())
            ->withGoogleCardTitle('Membership')
            ->withGoogleValidityWindow('2026-01-01T00:00:00Z', '2026-12-31T00:00:00Z')
            ->withSamsungMainImage(self::MAIN_IMG)
            ->withSamsungNotice('Valid for one year')
            ->build();

        $attrs = $this->attributes($built->samsung(), 'generic');
        self::assertSame(strtotime('2026-01-01T00:00:00Z') * 1000, $attrs['startDate']);
        self::assertSame(strtotime('2026-12-31T00:00:00Z') * 1000, $attrs['endDate']);
        self::assertSame('Valid for one year', $attrs['noticeDesc']);
    }

    public function testGenericWithoutNoticeThrows(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('noticeDesc');

        WalletPass::generic($this->context())->withSamsungMainImage(self::MAIN_IMG)->build()->samsung();
    }

    public function testMutateSamsungRunsBeforeValidation(): void
    {
        $built = WalletPass::generic($this->context())
            ->withSamsungMainImage(self::MAIN_IMG)
            ->mutateSamsung(static function (Card $card): void {
                $card->data[0]->attributes->noticeDesc = 'From mutator';
            })
            ->build();

        $attrs = $this->attributes($built->samsung(), 'generic');
        self::assertSame('From mutator', $attrs['noticeDesc']);
    }
}
