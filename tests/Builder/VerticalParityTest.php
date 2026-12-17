<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\Internal\MoneyHelper;
use Jolicode\WalletKit\Builder\Transit\TransitWalletBuilder;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidDateException;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPoints;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPointsBalance;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Beacon;
use Jolicode\WalletKit\Pass\Apple\Model\Nfc;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\PersonNameComponents;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * Builder data reaches every platform that can show it (Apple fields and semantic tags, Google and Samsung).
 */
final class VerticalParityTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    public function testTransitShowsRouteTimesSeatAndPassengerOnApple(): void
    {
        $built = $this->transit()->build();
        $data = $this->appleJson($built->apple());
        $structure = $data['boardingPass'];

        self::assertSame('PKTransitTypeTrain', $structure['transitType']);
        self::assertSame(['depart' => '2026-06-01T10:30:00+02:00'], self::values($structure['headerFields']));
        self::assertSame('PKDateStyleShort', $structure['headerFields'][0]['timeStyle']);
        self::assertTrue($structure['headerFields'][0]['ignoresTimeZone']);
        self::assertSame(['origin' => 'Paris', 'destination' => 'Lyon'], self::values($structure['primaryFields']));
        self::assertSame(['passenger' => 'Jane Doe'], self::values($structure['secondaryFields']));
        self::assertSame(['seat' => '42', 'boarding' => '2026-06-01T10:15:00+02:00', 'arrive' => '2026-06-01T12:30:00+02:00'], self::values($structure['auxiliaryFields']));
        self::assertSame(['ticket' => 'TCK-1'], self::values($structure['backFields']));

        $semantics = $data['semantics'];
        self::assertSame('Paris', $semantics['departureStationName']);
        self::assertSame('Lyon', $semantics['destinationStationName']);
        self::assertSame('Europe/Paris', $semantics['departureLocationTimeZone']);
        self::assertSame('2026-06-01T10:30:00+02:00', $semantics['originalDepartureDate']);
        self::assertSame('2026-06-01T12:30:00+02:00', $semantics['originalArrivalDate']);
        self::assertSame('2026-06-01T10:15:00+02:00', $semantics['originalBoardingDate']);
        self::assertSame([['seatNumber' => '42']], $semantics['seats']);
        self::assertSame(['familyName' => 'Doe', 'givenName' => 'Jane'], $semantics['passengerName']);
        self::assertSame('Rail Co', $semantics['transitProvider']);
        self::assertSame('TCK-1', $semantics['confirmationNumber']);
    }

    public function testTransitWithoutRouteKeepsTheTicketNumberInFront(): void
    {
        $context = $this->context();
        $built = WalletPass::transit($context, TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY)
            ->withLogo('https://example.com/logo.png')
            ->withTicketNumber('TCK-2')
            ->build();

        $structure = $this->appleJson($built->apple())['boardingPass'];
        self::assertSame(['ticket' => 'TCK-2'], self::values($structure['primaryFields']));
        self::assertArrayNotHasKey('backFields', $structure);
    }

    public function testTransitFillsTheGoogleTicketLegAndPassenger(): void
    {
        $built = $this->transit()->build();
        $object = $built->google()->passObject;
        self::assertInstanceOf(TransitObject::class, $object);

        $data = $this->serializer->normalize($object);
        self::assertIsArray($data);
        self::assertGoogleConformsTo('TransitObject', $data);

        self::assertSame('Jane Doe', $data['passengerNames']);
        self::assertSame('Paris', $data['ticketLeg']['originName']['defaultValue']['value']);
        self::assertSame('Lyon', $data['ticketLeg']['destinationName']['defaultValue']['value']);
        self::assertSame('2026-06-01T10:30:00', $data['ticketLeg']['departureDateTime']);
        self::assertSame('2026-06-01T12:30:00', $data['ticketLeg']['arrivalDateTime']);
        self::assertSame('42', $data['ticketLeg']['ticketSeat']['seat']);

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(BoardingPassAttributes::class, $attributes);
        self::assertSame('Jane Doe', $attributes->user);
    }

    /**
     * @return iterable<string, array{\Closure(TransitWalletBuilder): mixed}>
     */
    public static function transitWithoutAValidGoogleTicketLeg(): iterable
    {
        yield 'seat only' => [static fn (TransitWalletBuilder $b) => $b];
        yield 'destination only' => [static fn (TransitWalletBuilder $b) => $b->withRoute(null, 'Lyon')->withDepartureDateTime(new \DateTimeImmutable('2026-06-01 10:30'))];
        yield 'origin without departure' => [static fn (TransitWalletBuilder $b) => $b->withRoute('Paris', 'Lyon')];
        yield 'origin with an empty interval' => [static fn (TransitWalletBuilder $b) => $b->withRoute('Paris', 'Lyon')->withGoogleValidityWindow(null, null)];
    }

    /**
     * @param \Closure(TransitWalletBuilder): mixed $configure
     */
    #[DataProvider('transitWithoutAValidGoogleTicketLeg')]
    public function testTransitLeavesAnInvalidGoogleTicketLegOutButKeepsTheSamsungSeat(\Closure $configure): void
    {
        $builder = WalletPass::transit($this->context(), TransitTypeEnum::RAIL, TripTypeEnum::ONE_WAY)
            ->withLogo('https://example.com/logo.png')
            ->withTicketNumber('TCK-3')
            ->withSeatNumber('42');
        $configure($builder);
        $built = $builder->build();

        self::assertArrayNotHasKey('ticketLeg', $this->googleTransitJson($built->google()->passObject));

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(BoardingPassAttributes::class, $attributes);
        self::assertSame('42', $attributes->seatNumber);
    }

    public function testTransitOriginWithAValidityIntervalKeepsTheGoogleTicketLeg(): void
    {
        $built = WalletPass::transit($this->context(), TransitTypeEnum::RAIL, TripTypeEnum::ONE_WAY)
            ->withLogo('https://example.com/logo.png')
            ->withRoute('Paris', 'Lyon')
            ->withGoogleValidityWindow('2026-06-01T00:00:00Z', null)
            ->build();

        $data = $this->googleTransitJson($built->google()->passObject);
        self::assertSame('Paris', $data['ticketLeg']['originName']['defaultValue']['value']);
        self::assertSame('Lyon', $data['ticketLeg']['destinationName']['defaultValue']['value']);
        self::assertArrayNotHasKey('departureDateTime', $data['ticketLeg']);
    }

    public function testFlightSendsArrivalBoardingAndGateClosingTimesToGoogleAndApple(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $built = WalletPass::flight(
            $this->context(),
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC123'),
            new FlightHeader(flightNumber: '101'),
            new AirportInfo(airportIataCode: 'CDG'),
            new AirportInfo(airportIataCode: 'JFK'),
        )
            ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-06-01 10:30', $paris))
            ->withBoardingDateTime(new \DateTimeImmutable('2026-06-01 09:50', $paris))
            ->withGateClosingDateTime(new \DateTimeImmutable('2026-06-01 10:10', $paris))
            ->withArrivalDateTime(new \DateTimeImmutable('2026-06-01 12:45', new \DateTimeZone('America/New_York')))
            ->build();

        $class = $built->google()->issuerClass;
        self::assertInstanceOf(FlightClass::class, $class);
        self::assertSame('2026-06-01T10:30:00', $class->localScheduledDepartureDateTime);
        self::assertSame('2026-06-01T09:50:00', $class->localBoardingDateTime);
        self::assertSame('2026-06-01T10:10:00', $class->localGateClosingDateTime);
        self::assertSame('2026-06-01T12:45:00', $class->localScheduledArrivalDateTime);

        $semantics = $this->appleJson($built->apple())['semantics'];
        self::assertSame('2026-06-01T09:50:00+02:00', $semantics['originalBoardingDate']);
        self::assertSame('2026-06-01T12:45:00-04:00', $semantics['originalArrivalDate']);
        self::assertSame('America/New_York', $semantics['destinationLocationTimeZone']);
    }

    public function testGiftCardBalanceReachesApple(): void
    {
        $built = WalletPass::giftCard($this->context(), 'GC-1')
            ->withPin('1234')
            ->withBalanceMicros(12_500_000, 'EUR')
            ->build();

        $data = $this->appleJson($built->apple());
        $header = $data['storeCard']['headerFields'][0];
        self::assertSame(['key' => 'balance', 'value' => 12.5, 'label' => 'Balance', 'currencyCode' => 'EUR'], array_intersect_key($header, array_flip(['key', 'value', 'label', 'currencyCode'])));
        self::assertSame(['amount' => '12.5', 'currencyCode' => 'EUR'], $data['semantics']['balance']);
    }

    public function testLoyaltyPointsReachApple(): void
    {
        $built = WalletPass::loyalty($this->context(), 'Rewards')
            ->withProgramLogo('https://example.com/logo.png')
            ->withPoints('Points', 120)
            ->withSecondaryLoyaltyPoints(new LoyaltyPoints(label: 'Cashback', balance: new LoyaltyPointsBalance(money: new Money('3000000', 'USD'))))
            ->build();

        $structure = $this->appleJson($built->apple())['storeCard'];
        self::assertSame(['key' => 'points', 'value' => 120, 'label' => 'Points'], $structure['headerFields'][0]);
        self::assertSame(['program' => 'Rewards'], self::values($structure['primaryFields']));
        $secondary = array_column($structure['secondaryFields'], null, 'key');
        self::assertSame(['key' => 'secondaryPoints', 'value' => 3, 'label' => 'Cashback', 'currencyCode' => 'USD'], $secondary['secondaryPoints']);
    }

    public function testLoyaltyKeepsTheProgramAsTheOnlyPrimaryField(): void
    {
        $structure = $this->appleJson(WalletPass::loyalty($this->context(), 'Rewards')
            ->withProgramLogo('https://example.com/logo.png')
            ->withAccount('Jane Doe', 'M-42')
            ->build()
            ->apple())['storeCard'];

        self::assertSame(['program' => 'Rewards'], self::values($structure['primaryFields']));
        self::assertSame(['name' => 'Jane Doe', 'account' => 'M-42'], self::values($structure['secondaryFields']));

        $structure = $this->appleJson(WalletPass::loyalty($this->context())
            ->withProgramLogo('https://example.com/logo.png')
            ->withAccount('Jane Doe', 'M-42')
            ->build()
            ->apple())['storeCard'];

        self::assertSame(['name' => 'Jane Doe'], self::values($structure['primaryFields']), 'without a program, the member name is the primary field');
    }

    public function testOfferDetailsAndFinePrintReachApple(): void
    {
        $built = WalletPass::offer($this->context(), '20% off', 'Shop', RedemptionChannelEnum::BOTH)
            ->withDetails('On every shoe.')
            ->withFinePrint('One per customer.')
            ->build();

        $structure = $this->appleJson($built->apple())['coupon'];
        self::assertSame(['offer' => '20% off'], self::values($structure['primaryFields']), 'Apple shows a single primary field');
        self::assertSame(['provider' => 'Shop', 'details' => 'On every shoe.'], self::values($structure['secondaryFields']));
        self::assertSame(['finePrint' => 'One per customer.'], self::values($structure['backFields']));
    }

    public function testSamsungCouponExpiryFallsBackToTheAppleExpiration(): void
    {
        $built = WalletPass::offer($this->context(), '20% off', 'Shop', RedemptionChannelEnum::BOTH)
            ->withSamsungMainImage('https://example.com/main.png')
            ->withAppleExpiration('2030-01-01T00:00:00+00:00')
            ->build();

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(CouponAttributes::class, $attributes);
        self::assertSame(1_893_456_000_000, $attributes->expiry);
    }

    public function testInvalidDatesThrowWhenSet(): void
    {
        $builder = WalletPass::offer($this->context(), '20% off', 'Shop', RedemptionChannelEnum::BOTH);

        try {
            $builder->withAppleExpiration('not a date');
            self::fail('withAppleExpiration() accepted an invalid date');
        } catch (InvalidDateException) {
        }

        $this->expectException(InvalidDateException::class);
        $builder->withGoogleValidityWindow('2026-01-01T00:00:00Z', '31/12/2026');
    }

    public function testSamsungMillisDoNotDependOnTheServerTimeZone(): void
    {
        $default = date_default_timezone_get();
        $expiries = [];

        try {
            foreach (['Asia/Tokyo', 'UTC'] as $zone) {
                date_default_timezone_set($zone);
                $built = WalletPass::offer($this->context(), '20% off', 'Shop', RedemptionChannelEnum::BOTH)
                    ->withSamsungMainImage('https://example.com/main.png')
                    ->withAppleExpiration('2030-01-01T00:00:00')
                    ->build();
                $attributes = $built->samsung()->data[0]->attributes;
                self::assertInstanceOf(CouponAttributes::class, $attributes);
                $expiries[$zone] = $attributes->expiry;
                self::assertSame('2030-01-01T00:00:00+00:00', $built->apple()->expirationDate);
            }
        } finally {
            date_default_timezone_set($default);
        }

        self::assertSame(1_893_456_000_000, $expiries['Asia/Tokyo']);
        self::assertSame($expiries['UTC'], $expiries['Asia/Tokyo']);
    }

    public function testAppleOnlySetters(): void
    {
        $built = WalletPass::generic($this->context())
            ->withAppleRelevantDate('2026-06-01T10:00:00+02:00')
            ->addAppleBeacon(new Beacon(proximityUUID: 'E2C56DB5-DFFB-48D2-B060-D0F5A71096E0', major: 1))
            ->withAppleNfc(new Nfc(message: 'nfc-message', encryptionPublicKey: 'key'))
            ->withAppleLogoText('Example')
            ->withAppleSharingProhibited(true)
            ->withApplePreferredStyleSchemes(['posterEventTicket', 'eventTicket'])
            ->build();

        $data = $this->appleJson($built->apple());
        self::assertSame('2026-06-01T10:00:00+02:00', $data['relevantDate']);
        self::assertSame('E2C56DB5-DFFB-48D2-B060-D0F5A71096E0', $data['beacons'][0]['proximityUUID']);
        self::assertSame('nfc-message', $data['nfc']['message']);
        self::assertSame('Example', $data['logoText']);
        self::assertTrue($data['sharingProhibited']);
        self::assertSame(['posterEventTicket', 'eventTicket'], $data['preferredStyleSchemes']);
    }

    public function testAppleBeaconsAreLimitedToTen(): void
    {
        $builder = WalletPass::generic($this->context());
        for ($i = 0; $i < 10; ++$i) {
            $builder->addAppleBeacon(new Beacon(proximityUUID: 'E2C56DB5-DFFB-48D2-B060-D0F5A71096E0', major: $i));
        }

        $this->expectException(InvalidPayloadException::class);
        $builder->addAppleBeacon(new Beacon(proximityUUID: 'E2C56DB5-DFFB-48D2-B060-D0F5A71096E0'));
    }

    /**
     * @return iterable<string, array{?Money, ?string}>
     */
    public static function amounts(): iterable
    {
        yield 'decimal' => [new Money('12500000', 'EUR'), '12.5'];
        yield 'whole' => [new Money('3000000', 'EUR'), '3'];
        yield 'cents' => [new Money('10000', 'EUR'), '0.01'];
        yield 'zero' => [new Money('0', 'EUR'), '0'];
        yield 'negative' => [new Money('-1500000', 'EUR'), '-1.5'];
        yield 'not a number' => [new Money('abc', 'EUR'), null];
        yield 'none' => [null, null];
    }

    #[DataProvider('amounts')]
    public function testMicrosConvertToExactDecimals(?Money $money, ?string $expected): void
    {
        self::assertSame($expected, MoneyHelper::decimal($money));
    }

    private function transit(): TransitWalletBuilder
    {
        $paris = new \DateTimeZone('Europe/Paris');

        return WalletPass::transit($this->context(), TransitTypeEnum::RAIL, TripTypeEnum::ONE_WAY)
            ->withLogo('https://example.com/logo.png')
            ->withTicketNumber('TCK-1')
            ->withRoute('Paris', 'Lyon')
            ->withSeatNumber('42')
            ->withPassengerName('Jane Doe', new PersonNameComponents(familyName: 'Doe', givenName: 'Jane'))
            ->withDepartureDateTime(new \DateTimeImmutable('2026-06-01 10:30', $paris))
            ->withBoardingDateTime(new \DateTimeImmutable('2026-06-01 10:15', $paris))
            ->withArrivalDateTime(new \DateTimeImmutable('2026-06-01 12:30', $paris));
    }

    private function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())
            ->withApple(teamIdentifier: 'TEAM1', passTypeIdentifier: 'pass.com.example', serialNumber: 'SN-1', organizationName: 'Rail Co', description: 'Example pass')
            ->withGoogle(classId: '3388000000012345.class', objectId: '3388000000012345.object')
            ->withSamsung(refId: 'ref-1', appLinkLogo: 'https://example.com/app.png', appLinkName: 'App', appLinkData: 'https://example.com/app');
    }

    /**
     * @return array<string, mixed>
     */
    private function appleJson(Pass $pass): array
    {
        $data = $this->serializer->normalize($pass);
        self::assertIsArray($data);
        self::assertAppleConforms($data);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function googleTransitJson(object $object): array
    {
        self::assertInstanceOf(TransitObject::class, $object);
        $data = $this->serializer->normalize($object);
        self::assertIsArray($data);
        self::assertGoogleConformsTo('TransitObject', $data);

        return $data;
    }

    /**
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed> key => value
     */
    private static function values(array $fields): array
    {
        return array_column($fields, 'value', 'key');
    }
}
