<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Builder\EventTicket\EventTicketWalletBuilder;
use Jolicode\WalletKit\Builder\Generic\GenericWalletBuilder;
use Jolicode\WalletKit\Builder\PassDesigner\ArrayImageUrlResolver;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use PHPUnit\Framework\TestCase;

/**
 * How the template's texts, dates and Apple fields reach each platform.
 */
final class TemplateMappingTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/PassDesigner/';

    private string $defaultTimeZone;

    protected function setUp(): void
    {
        // Dates without an offset must not depend on the server's time zone.
        $this->defaultTimeZone = date_default_timezone_get();
        date_default_timezone_set('UTC');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimeZone);
    }

    public function testFlightDatesWithoutOffsetTakeTheLocationTimeZones(): void
    {
        $pass = $this->load('BoardingPass')->pass();
        \assert(null !== $pass->semantics);
        $pass->semantics->originalDepartureDate = '2027-05-10T10:30:00';
        $pass->semantics->originalBoardingDate = '2027-05-10T09:50:00';
        $pass->semantics->departureLocationTimeZone = 'Europe/Paris';
        $pass->semantics->originalArrivalDate = '2027-05-10T12:45:00';
        $pass->semantics->destinationLocationTimeZone = 'America/New_York';

        $built = PassDesignerTemplate::fromPass($pass, $this->load('BoardingPass')->images())->toBuilder($this->context(), $this->urls())->build();

        $class = $built->google()->issuerClass;
        self::assertInstanceOf(FlightClass::class, $class);
        self::assertSame('2027-05-10T10:30:00', $class->localScheduledDepartureDateTime);
        self::assertSame('2027-05-10T09:50:00', $class->localBoardingDateTime);
        self::assertSame('2027-05-10T12:45:00', $class->localScheduledArrivalDateTime);

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(BoardingPassAttributes::class, $attributes);
        self::assertSame('UTC+02:00', $attributes->estimatedOrActualStartDateUtcOffset);
        self::assertSame((new \DateTimeImmutable('2027-05-10T10:30:00+02:00'))->getTimestamp() * 1000, $attributes->estimatedOrActualStartDate);
        self::assertSame('UTC+02:00', $attributes->boardingTimeUtcOffset);
        self::assertSame('UTC-04:00', $attributes->estimatedOrActualEndDateUtcOffset);
        self::assertSame((new \DateTimeImmutable('2027-05-10T12:45:00-04:00'))->getTimestamp() * 1000, $attributes->estimatedOrActualEndDate);
    }

    public function testFlightDateOffsetWinsOverTheTimeZoneTag(): void
    {
        $pass = $this->load('BoardingPass')->pass();
        \assert(null !== $pass->semantics);
        $pass->semantics->departureLocationTimeZone = 'Asia/Tokyo';

        $attributes = PassDesignerTemplate::fromPass($pass, $this->load('BoardingPass')->images())->toBuilder($this->context(), $this->urls())->build()->samsung()->data[0]->attributes;

        self::assertInstanceOf(BoardingPassAttributes::class, $attributes);
        self::assertSame('UTC+02:00', $attributes->estimatedOrActualStartDateUtcOffset);
    }

    public function testTransitDatesWithoutOffsetTakeTheLocationTimeZones(): void
    {
        $pass = $this->load('Train')->pass();
        \assert(null !== $pass->semantics);
        $pass->semantics->originalDepartureDate = '2027-03-01T08:00:00';
        $pass->semantics->departureLocationTimeZone = 'Europe/Paris';
        $pass->semantics->originalArrivalDate = '2027-03-01T10:00:00';
        $pass->semantics->destinationLocationTimeZone = 'Europe/London';

        $built = PassDesignerTemplate::fromPass($pass, $this->load('Train')->images())->toBuilder($this->context(), $this->urls())->build();

        $object = $built->google()->passObject;
        self::assertInstanceOf(TransitObject::class, $object);
        $leg = $object->ticketLeg;
        self::assertNotNull($leg);
        self::assertSame('2027-03-01T08:00:00', $leg->departureDateTime);
        self::assertSame('2027-03-01T10:00:00', $leg->arrivalDateTime);

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(BoardingPassAttributes::class, $attributes);
        self::assertSame('UTC+01:00', $attributes->estimatedOrActualStartDateUtcOffset);
        self::assertSame('UTC+00:00', $attributes->estimatedOrActualEndDateUtcOffset);
    }

    public function testOrganizationNameAndBarcodeCaptionAreLocalized(): void
    {
        $pass = $this->load('Generic')->pass();
        $pass->organizationName = 'ORG_NAME';
        $pass->logoText = null;
        $pass->barcodes[0]->altText = 'BARCODE_CAPTION';
        $template = PassDesignerTemplate::fromPass($pass, $this->load('Generic')->images(), localizations: [
            'en' => ['ORG_NAME' => 'Gym Club', 'BARCODE_CAPTION' => 'Show at the desk'],
            'fr' => ['ORG_NAME' => 'Club de gym', 'BARCODE_CAPTION' => "Montrer à l'accueil"],
        ]);

        $built = $template->toBuilder($this->context(), $this->urls())->build();
        $object = $built->google()->passObject;
        self::assertInstanceOf(GenericObject::class, $object);
        self::assertSame('Gym Club', $object->cardTitle?->defaultValue?->value);
        self::assertSame('Show at the desk', $object->barcode?->alternateText);
        self::assertSame('BARCODE_CAPTION', $built->apple()->barcodes[0]->altText, 'Apple Wallet localizes the key itself.');

        $french = $template->toBuilder($this->context(), $this->urls(), locale: 'fr')->build()->google()->passObject;
        self::assertSame("Montrer à l'accueil", $french->barcode?->alternateText);
    }

    public function testDescriptionIsLocalized(): void
    {
        $pass = $this->load('Train')->pass();
        $pass->description = 'DESCRIPTION';
        $template = PassDesignerTemplate::fromPass($pass, $this->load('Train')->images(), localizations: ['en' => ['DESCRIPTION' => 'Train ticket']]);

        $attributes = $template->toBuilder($this->context(), $this->urls())->build()->samsung()->data[0]->attributes;

        self::assertInstanceOf(BoardingPassAttributes::class, $attributes);
        self::assertSame('Train ticket', $attributes->title);
    }

    public function testIdentityTakenFromTheTemplateIsLocalizedForGoogleAndSamsung(): void
    {
        $pass = $this->load('Event')->pass();
        $pass->organizationName = 'ORG_NAME';
        $template = PassDesignerTemplate::fromPass($pass, $this->load('Event')->images(), localizations: ['en' => ['ORG_NAME' => 'Music Hall']]);
        $context = $template->appleContext(
            (new WalletPlatformContext())
                ->withGoogle(classId: '3388000000012345.class', objectId: '3388000000012345.object')
                ->withSamsung(refId: 'ref-1', appLinkLogo: 'https://example.com/app-logo.png', appLinkName: 'Example App', appLinkData: 'https://example.com/app'),
            'SN-42',
        );

        $built = $template->toBuilder($context, $this->urls())->build();

        self::assertSame('ORG_NAME', $built->apple()->organizationName, 'Apple Wallet localizes the key itself.');
        $class = $built->google()->issuerClass;
        self::assertInstanceOf(EventTicketClass::class, $class);
        self::assertSame('Music Hall', $class->issuerName);
        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(EventTicketAttributes::class, $attributes);
        self::assertSame('Music Hall', $attributes->providerName);
    }

    public function testFieldValueDropsTheStaleAttributedValue(): void
    {
        $pass = $this->load('Generic')->pass();
        $pass->structure->secondaryFields[0]->attributedValue = '<a href="https://example.com/2026">2026</a>';
        $template = PassDesignerTemplate::fromPass($pass, $this->load('Generic')->images());

        $personalized = $template->withFieldValue('since', '2027');

        self::assertNull($personalized->field('since')->attributedValue);
        self::assertSame('<a href="https://example.com/2026">2026</a>', $template->field('since')->attributedValue, 'The template is immutable.');
        $built = $personalized->toBuilder($this->context(), $this->urls())->build();
        self::assertNull($built->apple()->structure->secondaryFields[0]->attributedValue);
        self::assertSame('2027', $built->apple()->structure->secondaryFields[0]->value);
    }

    public function testExplicitPassStructureWinsOverTheTemplate(): void
    {
        $builder = $this->load('Generic')->toBuilder($this->context(), $this->urls());
        self::assertInstanceOf(GenericWalletBuilder::class, $builder);

        $default = $builder->build()->apple();
        self::assertSame('name', $default->structure->primaryFields[0]->key, 'Without withPassStructure(), the template fields are kept.');

        $structure = new PassStructure(primaryFields: [new Field(key: 'custom', value: 'Custom')]);
        $apple = $builder->withPassStructure($structure)->build()->apple();

        self::assertSame('custom', $apple->structure->primaryFields[0]->key);
        self::assertSame([], $apple->structure->backFields);
        self::assertSame(PassTypeEnum::GENERIC, $apple->passType, 'The template style is still applied.');
    }

    public function testEventWithoutSemanticTagsBuildsForSamsung(): void
    {
        $pass = $this->load('Event')->pass();
        $pass->semantics = null;
        $builder = PassDesignerTemplate::fromPass($pass, $this->load('Event')->images())->toBuilder($this->context(), $this->urls());
        self::assertInstanceOf(EventTicketWalletBuilder::class, $builder);

        // Samsung needs a start date: the template's relevant date is not one, so give it the validity window.
        $built = $builder->withGoogleValidityWindow('2027-06-01T20:00:00+02:00', null)->build();

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(EventTicketAttributes::class, $attributes);
        self::assertSame('TICKET-0000', $attributes->reservationNumber);
        self::assertSame('TICKET-0000', $built->google()->passObject->ticketNumber ?? null);
    }

    private function load(string $name): PassDesignerTemplate
    {
        return PassDesignerTemplate::load(self::FIXTURES . $name . '.pkpasstemplate');
    }

    private function urls(): ArrayImageUrlResolver
    {
        $urls = [];
        foreach (ApplePassImageEnum::cases() as $image) {
            $urls[$image->value] = 'https://cdn.example.com/' . $image->value . '.png';
        }

        return new ArrayImageUrlResolver($urls);
    }

    private function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())
            ->withApple(
                teamIdentifier: 'TEAM123456',
                passTypeIdentifier: 'pass.com.example.context',
                serialNumber: 'SN-42',
                organizationName: 'Context Org',
                description: 'Context description',
            )
            ->withGoogle(classId: '3388000000012345.class', objectId: '3388000000012345.object')
            ->withSamsung(
                refId: 'ref-1',
                appLinkLogo: 'https://example.com/app-logo.png',
                appLinkName: 'Example App',
                appLinkData: 'https://example.com/app',
                providerName: 'Example Provider',
            );
    }
}
