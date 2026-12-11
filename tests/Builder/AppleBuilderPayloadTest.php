<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidAppleWebServiceException;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Apple\Model\Location;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class AppleBuilderPayloadTest extends TestCase
{
    use PayloadAssertTrait;

    private const string TOKEN = 'vxwxd7J8AlNNFPS8k0a0FfUFtq0ewzFdc';

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private function context(?string $webServiceURL = null, ?string $token = null): WalletPlatformContext
    {
        return (new WalletPlatformContext())
            ->withAppleDefaults(
                teamIdentifier: 'TEAM1',
                passTypeIdentifier: 'pass.com.example',
                webServiceURL: $webServiceURL,
                authenticationToken: $token,
            )
            ->withApple(
                teamIdentifier: 'TEAM1',
                passTypeIdentifier: 'pass.com.example',
                serialNumber: 'SN-1',
                organizationName: 'Example Org',
                description: 'Example pass',
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function passJson(WalletPlatformContext $ctx): array
    {
        $data = $this->serializer->normalize(WalletPass::generic($ctx)->build()->apple());
        self::assertIsArray($data);
        self::assertAppleConforms($data);

        return $data;
    }

    public function testAppleWebServiceFromContextReachesPassJson(): void
    {
        $data = $this->passJson($this->context('https://example.com/wallet/', self::TOKEN));

        self::assertSame('https://example.com/wallet/', $data['webServiceURL']);
        self::assertSame(self::TOKEN, $data['authenticationToken']);
    }

    public function testBuilderWebServiceOverridesContext(): void
    {
        $built = WalletPass::generic($this->context('https://example.com/wallet/', self::TOKEN))
            ->withAppleWebService('https://override.example.com/', 'override-token-1234567890')
            ->build();

        $data = $this->serializer->normalize($built->apple());
        self::assertSame('https://override.example.com/', $data['webServiceURL']);
        self::assertSame('override-token-1234567890', $data['authenticationToken']);
    }

    public function testPerPassTokenCompletesContextUrl(): void
    {
        $built = WalletPass::generic($this->context('https://example.com/wallet/'))
            ->withAppleAuthenticationToken(self::TOKEN)
            ->build();

        $data = $this->serializer->normalize($built->apple());
        self::assertSame('https://example.com/wallet/', $data['webServiceURL']);
        self::assertSame(self::TOKEN, $data['authenticationToken']);
    }

    public function testContextUrlWithoutTokenThrows(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context('https://example.com/wallet/'))->build();
    }

    public function testInsecureContextUrlThrows(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context('http://example.com/wallet/', self::TOKEN))->build();
    }

    public function testShortContextTokenThrows(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context('https://example.com/wallet/', 'short'))->build();
    }

    public function testInsecureBuilderUrlThrowsTypedException(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context())->withAppleWebService('http://example.com/');
    }

    public function testNoWebServiceIsOmitted(): void
    {
        $data = $this->passJson($this->context());

        self::assertArrayNotHasKey('webServiceURL', $data);
        self::assertArrayNotHasKey('authenticationToken', $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizedPass(?Pass $pass): array
    {
        $data = $this->serializer->normalize($pass);
        self::assertIsArray($data);
        self::assertAppleConforms($data);

        return $data;
    }

    /**
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, array<string, mixed>>
     */
    private static function fieldsByKey(array $fields): array
    {
        return array_column($fields, null, 'key');
    }

    public function testEmptyGenericStructureEncodesAsJsonObject(): void
    {
        $json = $this->serializer->serialize(WalletPass::generic($this->context())->build()->apple(), 'json');

        self::assertStringContainsString('"generic":{}', $json);
    }

    public function testLoneTokenWithoutUrlOmitsWebService(): void
    {
        $built = WalletPass::generic($this->context())
            ->withAppleAuthenticationToken(self::TOKEN)
            ->build();

        $data = $this->normalizedPass($built->apple());
        self::assertArrayNotHasKey('webServiceURL', $data);
        self::assertArrayNotHasKey('authenticationToken', $data);
    }

    public function testEventTicketMapsVenueScheduleAndSemantics(): void
    {
        $built = WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withTicketHolderName('Jane Doe')
            ->withVenue('Main Hall', '1 Rue de la Paix, Paris')
            ->withEventDateTime(
                new \DateTimeImmutable('2026-07-20T20:00:00+02:00'),
                new \DateTimeImmutable('2026-07-20T23:00:00+02:00'),
                new \DateTimeImmutable('2026-07-20T19:00:00+02:00'),
            )
            ->build();

        $data = $this->normalizedPass($built->apple());

        $auxiliary = self::fieldsByKey($data['eventTicket']['auxiliaryFields']);
        self::assertSame('Main Hall', $auxiliary['venue']['value']);
        self::assertSame('2026-07-20T20:00:00+02:00', $auxiliary['date']['value']);
        self::assertSame('PKDateStyleMedium', $auxiliary['date']['dateStyle']);
        self::assertSame('PKDateStyleShort', $auxiliary['date']['timeStyle']);

        $back = self::fieldsByKey($data['eventTicket']['backFields']);
        self::assertSame('2026-07-20T19:00:00+02:00', $back['doors']['value']);
        self::assertSame('1 Rue de la Paix, Paris', $back['venue-address']['value']);

        self::assertSame([['startDate' => '2026-07-20T19:00:00+02:00', 'endDate' => '2026-07-20T23:00:00+02:00']], $data['relevantDates']);

        self::assertSame('Big Concert', $data['semantics']['eventName']);
        self::assertSame('2026-07-20T20:00:00+02:00', $data['semantics']['eventStartDate']);
        self::assertSame('2026-07-20T23:00:00+02:00', $data['semantics']['eventEndDate']);
        self::assertSame('Main Hall', $data['semantics']['venueName']);
        self::assertSame('Jane Doe', $data['semantics']['attendeeName']);
    }

    public function testEventTicketWithStartOnlyHasSingleRelevantDate(): void
    {
        $built = WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withEventDateTime(new \DateTimeImmutable('2026-07-20T20:00:00+02:00'))
            ->build();

        $data = $this->normalizedPass($built->apple());
        self::assertSame([['date' => '2026-07-20T20:00:00+02:00']], $data['relevantDates']);
        self::assertArrayNotHasKey('backFields', $data['eventTicket']);
    }

    public function testFlightMapsSeatingDepartureAndSemantics(): void
    {
        $built = WalletPass::flight(
            $this->context(),
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC123'),
            new FlightHeader(carrier: new FlightCarrier(carrierIataCode: 'ZZ'), flightNumber: '101'),
            new AirportInfo(airportIataCode: 'SFO', terminal: '2', gate: 'A1'),
            new AirportInfo(airportIataCode: 'LAX', terminal: '4'),
        )
            ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(boardingGroup: 'B', seatNumber: '12A', seatClass: 'Economy', sequenceNumber: '042'))
            ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-06-01 10:30', new \DateTimeZone('America/Los_Angeles')))
            ->build();

        $data = $this->normalizedPass($built->apple());
        $structure = $data['boardingPass'];

        $header = self::fieldsByKey($structure['headerFields']);
        self::assertSame('101', $header['flight']['value']);
        self::assertSame('2026-06-01T10:30:00-07:00', $header['depart']['value']);
        self::assertSame('PKDateStyleShort', $header['depart']['timeStyle']);

        $auxiliary = self::fieldsByKey($structure['auxiliaryFields']);
        self::assertSame('A1', $auxiliary['gate']['value']);
        self::assertSame('B', $auxiliary['group']['value']);
        self::assertSame('12A', $auxiliary['seat']['value']);
        self::assertSame('Economy', $auxiliary['class']['value']);

        self::assertSame([['date' => '2026-06-01T10:30:00-07:00']], $data['relevantDates']);

        $semantics = $data['semantics'];
        self::assertSame('ZZ', $semantics['airlineCode']);
        self::assertSame(101, $semantics['flightNumber']);
        self::assertSame('ZZ101', $semantics['flightCode']);
        self::assertSame('SFO', $semantics['departureAirportCode']);
        self::assertSame('A1', $semantics['departureGate']);
        self::assertSame('2', $semantics['departureTerminal']);
        self::assertSame('LAX', $semantics['destinationAirportCode']);
        self::assertSame('4', $semantics['destinationTerminal']);
        self::assertSame('2026-06-01T10:30:00-07:00', $semantics['originalDepartureDate']);
        self::assertSame('America/Los_Angeles', $semantics['departureLocationTimeZone']);
        self::assertSame('B', $semantics['boardingGroup']);
        self::assertSame('042', $semantics['boardingSequenceNumber']);
        self::assertSame('ABC123', $semantics['confirmationNumber']);
        self::assertSame([['seatNumber' => '12A', 'seatType' => 'Economy']], $semantics['seats']);
    }

    public function testFlightWithoutAirportCodesSkipsEmptyFields(): void
    {
        $built = WalletPass::flight(
            $this->context(),
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC123'),
            new FlightHeader(flightNumber: 'ZZ1A'),
            new AirportInfo(),
            new AirportInfo(),
        )->build();

        $data = $this->normalizedPass($built->apple());

        self::assertArrayNotHasKey('primaryFields', $data['boardingPass']);
        self::assertStringNotContainsString('"value":""', $this->serializer->serialize($built->apple(), 'json'));
        self::assertArrayNotHasKey('flightNumber', $data['semantics']);
        self::assertArrayNotHasKey('relevantDates', $data);
    }

    public function testLoyaltyMapsAccountId(): void
    {
        $built = WalletPass::loyalty($this->context(), 'Rewards')
            ->withAccount('Jane Doe', 'ACC-9')
            ->build();

        $data = $this->normalizedPass($built->apple());

        $secondary = self::fieldsByKey($data['storeCard']['secondaryFields']);
        self::assertSame('ACC-9', $secondary['account']['value']);
        self::assertSame('Rewards', $data['semantics']['membershipProgramName']);
        self::assertSame('ACC-9', $data['semantics']['membershipProgramNumber']);
    }

    public function testAppleRelevanceOptions(): void
    {
        $built = WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withEventDateTime(new \DateTimeImmutable('2026-07-20T20:00:00+02:00'))
            ->addAppleRelevantDate(RelevantDate::at('2026-07-21T10:00:00+02:00'))
            ->addAppleLocation(new Location(48.8566, 2.3522, relevantText: 'Welcome'))
            ->withAppleMaxDistance(150.0)
            ->build();

        $data = $this->normalizedPass($built->apple());

        // Explicit relevant dates replace the derived ones.
        self::assertSame([['date' => '2026-07-21T10:00:00+02:00']], $data['relevantDates']);
        self::assertSame([['latitude' => 48.8566, 'longitude' => 2.3522, 'relevantText' => 'Welcome']], $data['locations']);
        self::assertSame(150.0, $data['maxDistance']);
    }

    public function testAppleLocationsAreLimitedToTen(): void
    {
        $builder = WalletPass::generic($this->context());
        for ($i = 0; $i < 10; ++$i) {
            $builder->addAppleLocation(new Location(48.0 + $i / 100, 2.0));
        }

        $this->expectException(InvalidPayloadException::class);

        $builder->addAppleLocation(new Location(49.0, 2.0));
    }

    public function testAppleSemanticsOverrideDerivedTagsKeyByKey(): void
    {
        $built = WalletPass::eventTicket($this->context(), 'Big Concert')
            ->withVenue('Main Hall')
            ->withAppleSemantics(new SemanticTags(eventName: 'The Big Concert', venueRoom: 'Room 3'))
            ->build();

        $semantics = $this->normalizedPass($built->apple())['semantics'];

        self::assertSame('The Big Concert', $semantics['eventName']);
        self::assertSame('Room 3', $semantics['venueRoom']);
        self::assertSame('Main Hall', $semantics['venueName']);
    }

    public function testAppleSemanticsOnVerticalWithoutDerivedTags(): void
    {
        $built = WalletPass::generic($this->context())
            ->withAppleSemantics(new SemanticTags(venueName: 'Main Hall'))
            ->build();

        self::assertSame(['venueName' => 'Main Hall'], $this->normalizedPass($built->apple())['semantics']);
    }
}
