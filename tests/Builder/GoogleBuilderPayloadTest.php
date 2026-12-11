<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\MissingRequiredFieldException;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * Builder output for Google Wallet, checked against the pinned discovery document.
 */
final class GoogleBuilderPayloadTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private function googleOnly(): WalletPlatformContext
    {
        return (new WalletPlatformContext())->withGoogle(
            classId: '3388000000012345.class',
            objectId: '3388000000012345.object',
            issuerName: 'Issuer Inc.',
        );
    }

    private function dual(): WalletPlatformContext
    {
        return $this->googleOnly()->withApple(
            teamIdentifier: 'TEAM1',
            passTypeIdentifier: 'pass.com.example',
            serialNumber: 'SN-1',
            organizationName: 'Example Org',
            description: 'Example pass',
        );
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function assertPairConforms(GoogleWalletPair $pair, string $vertical): array
    {
        $class = $this->serializer->normalize($pair->issuerClass);
        $object = $this->serializer->normalize($pair->passObject);
        self::assertIsArray($class);
        self::assertIsArray($object);
        self::assertGoogleConformsTo($vertical . 'Class', $class);
        self::assertGoogleConformsTo($vertical . 'Object', $object);

        return [$class, $object];
    }

    private function flight(WalletPlatformContext $ctx): \Jolicode\WalletKit\Builder\Flight\FlightWalletBuilder
    {
        return WalletPass::flight(
            $ctx,
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC'),
            new FlightHeader(carrier: new FlightCarrier(carrierIataCode: 'ZZ'), flightNumber: '101'),
            new AirportInfo(airportIataCode: 'SFO'),
            new AirportInfo(airportIataCode: 'LAX'),
        );
    }

    public function testDefaultReviewStatusIsNeverDraft(): void
    {
        $built = WalletPass::offer($this->googleOnly(), 'Deal', 'Shop', RedemptionChannelEnum::INSTORE)->build();

        [$class] = $this->assertPairConforms($built->google(), 'Offer');
        self::assertSame('UNDER_REVIEW', $class['reviewStatus']);
    }

    public function testGenericDefaultsRequiredHeaderAndCardTitle(): void
    {
        $built = WalletPass::generic($this->dual())->build();

        [, $object] = $this->assertPairConforms($built->google(), 'Generic');
        self::assertSame('Example Org', $object['cardTitle']['defaultValue']['value']);
        self::assertSame('Example pass', $object['header']['defaultValue']['value']);
    }

    public function testGenericHeaderCanBeSet(): void
    {
        $built = WalletPass::generic($this->googleOnly())
            ->withGoogleCardTitle('Membership')
            ->withGoogleHeader('Jane Doe')
            ->build();

        [, $object] = $this->assertPairConforms($built->google(), 'Generic');
        self::assertSame('Membership', $object['cardTitle']['defaultValue']['value']);
        self::assertSame('Jane Doe', $object['header']['defaultValue']['value']);
    }

    public function testGenericGoogleOnlyFallsBackToIssuerName(): void
    {
        $built = WalletPass::generic($this->googleOnly())->build();

        [, $object] = $this->assertPairConforms($built->google(), 'Generic');
        self::assertSame('Issuer Inc.', $object['cardTitle']['defaultValue']['value']);
        self::assertSame('Issuer Inc.', $object['header']['defaultValue']['value']);
    }

    public function testOfferBackgroundColorOnlyOnClass(): void
    {
        $built = WalletPass::offer($this->googleOnly(), 'Deal', 'Shop', RedemptionChannelEnum::INSTORE)
            ->withBackgroundColor(Color::fromHex('#112233'))
            ->addAppleBarcode(new Barcode(null, BarcodeFormatEnum::QR, 'M', 'utf-8'))
            ->build();

        [$class, $object] = $this->assertPairConforms($built->google(), 'Offer');
        self::assertSame('#112233', $class['hexBackgroundColor']);
        self::assertArrayNotHasKey('hexBackgroundColor', $object);
    }

    /**
     * @return iterable<string, array{BarcodeFormatEnum, string}>
     */
    public static function appleBarcodeFormats(): iterable
    {
        yield 'QR' => [BarcodeFormatEnum::QR, 'QR_CODE'];
        yield 'PDF417' => [BarcodeFormatEnum::PDF417, 'PDF_417'];
        yield 'Aztec' => [BarcodeFormatEnum::AZTEC, 'AZTEC'];
        yield 'Code128' => [BarcodeFormatEnum::CODE_128, 'CODE_128'];
        yield 'Code39' => [BarcodeFormatEnum::CODE_39, 'CODE_39'];
        yield 'Codabar' => [BarcodeFormatEnum::CODABAR, 'CODABAR'];
        yield 'EAN13' => [BarcodeFormatEnum::EAN_13, 'EAN_13'];
        yield 'I2of5' => [BarcodeFormatEnum::I2OF5, 'ITF_14'];
    }

    #[DataProvider('appleBarcodeFormats')]
    public function testAppleBarcodeFormatMapsToGoogleType(BarcodeFormatEnum $format, string $googleType): void
    {
        $built = WalletPass::giftCard($this->googleOnly(), '4111')
            ->addAppleBarcode(new Barcode(null, $format, '12345678901231', 'iso-8859-1'))
            ->build();

        [, $object] = $this->assertPairConforms($built->google(), 'GiftCard');
        self::assertSame($googleType, $object['barcode']['type']);
        self::assertSame('12345678901231', $object['barcode']['value']);
    }

    public function testGiftCardConforms(): void
    {
        $built = WalletPass::giftCard($this->googleOnly(), '4111')
            ->withPin('1234')
            ->withBackgroundColor(Color::fromHex('#112233'))
            ->build();

        [$class, $object] = $this->assertPairConforms($built->google(), 'GiftCard');
        self::assertSame('#112233', $class['hexBackgroundColor']);
        self::assertArrayNotHasKey('hexBackgroundColor', $object);
    }

    public function testLoyaltyRequiresProgramLogo(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('programLogo');

        WalletPass::loyalty($this->googleOnly(), 'Rewards')->build();
    }

    public function testLoyaltyConforms(): void
    {
        $built = WalletPass::loyalty($this->googleOnly(), 'Rewards')
            ->withProgramLogo('https://example.com/logo.png')
            ->withAccount('Jane', 'ACC-1')
            ->withBackgroundColor(Color::fromHex('#112233'))
            ->build();

        [$class, $object] = $this->assertPairConforms($built->google(), 'Loyalty');
        self::assertSame('https://example.com/logo.png', $class['programLogo']['sourceUri']['uri']);
        self::assertSame('Rewards', $class['programName']);
        self::assertArrayNotHasKey('hexBackgroundColor', $object);
    }

    public function testLoyaltyProgramNameDefaultsToIssuer(): void
    {
        $built = WalletPass::loyalty($this->googleOnly())
            ->withProgramLogo('https://example.com/logo.png')
            ->build();

        [$class] = $this->assertPairConforms($built->google(), 'Loyalty');
        self::assertSame('Issuer Inc.', $class['programName']);
    }

    public function testEventTicketConforms(): void
    {
        $built = WalletPass::eventTicket($this->googleOnly(), 'Big Concert')
            ->withVenue('Main Hall', '1 Music Street')
            ->withEventDateTime(
                new \DateTimeImmutable('2026-07-20T20:00:00+02:00'),
                new \DateTimeImmutable('2026-07-20T23:00:00+02:00'),
                new \DateTimeImmutable('2026-07-20T19:00:00+02:00'),
            )
            ->withTicketNumber('T-1')
            ->build();

        [$class] = $this->assertPairConforms($built->google(), 'EventTicket');
        self::assertSame('Big Concert', $class['eventName']['defaultValue']['value']);
        self::assertSame('Main Hall', $class['venue']['name']['defaultValue']['value']);
        self::assertSame('1 Music Street', $class['venue']['address']['defaultValue']['value']);
        self::assertSame('2026-07-20T20:00:00+02:00', $class['dateTime']['start']);
        self::assertSame('2026-07-20T23:00:00+02:00', $class['dateTime']['end']);
        self::assertSame('2026-07-20T19:00:00+02:00', $class['dateTime']['doorsOpen']);
    }

    public function testFlightRequiresScheduledDeparture(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('localScheduledDepartureDateTime');

        $this->flight($this->googleOnly())->build();
    }

    public function testFlightScheduledDepartureIsLocalWithoutOffset(): void
    {
        $built = $this->flight($this->googleOnly())
            ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-08-15T10:00:00-07:00'))
            ->build();

        [$class] = $this->assertPairConforms($built->google(), 'Flight');
        self::assertSame('2026-08-15T10:00:00', $class['localScheduledDepartureDateTime']);
    }

    public function testFlightScheduledDepartureDefaultsFromValidityStart(): void
    {
        $built = $this->flight($this->googleOnly())
            ->withGoogleValidityWindow('2026-08-15T10:00:00-07:00', null)
            ->build();

        [$class] = $this->assertPairConforms($built->google(), 'Flight');
        self::assertSame('2026-08-15T10:00:00', $class['localScheduledDepartureDateTime']);
    }

    public function testTransitRequiresLogo(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('logo');

        WalletPass::transit($this->googleOnly(), TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY)->build();
    }

    public function testTransitConforms(): void
    {
        $built = WalletPass::transit($this->googleOnly(), TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY)
            ->withLogo('https://example.com/logo.png')
            ->withTicketNumber('BUS-7')
            ->build();

        [$class] = $this->assertPairConforms($built->google(), 'Transit');
        self::assertSame('https://example.com/logo.png', $class['logo']['sourceUri']['uri']);
    }

    public function testMutateGoogleCanSupplyRequiredFields(): void
    {
        $built = WalletPass::transit($this->googleOnly(), TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY)
            ->mutateGoogle(static function (GoogleWalletPair $pair): void {
                self::assertInstanceOf(TransitClass::class, $pair->issuerClass);
                $pair->issuerClass->logo = new Image(new ImageUri('https://example.com/mutated.png'));
            })
            ->build();

        [$class] = $this->assertPairConforms($built->google(), 'Transit');
        self::assertSame('https://example.com/mutated.png', $class['logo']['sourceUri']['uri']);
    }
}
