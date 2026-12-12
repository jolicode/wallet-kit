<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Builder\EventTicket\EventTicketWalletBuilder;
use Jolicode\WalletKit\Builder\Flight\FlightWalletBuilder;
use Jolicode\WalletKit\Builder\Generic\GenericWalletBuilder;
use Jolicode\WalletKit\Builder\GiftCard\GiftCardWalletBuilder;
use Jolicode\WalletKit\Builder\Loyalty\LoyaltyWalletBuilder;
use Jolicode\WalletKit\Builder\Offer\OfferWalletBuilder;
use Jolicode\WalletKit\Builder\PassDesigner\ArrayImageUrlResolver;
use Jolicode\WalletKit\Builder\PassDesigner\CallableImageUrlResolver;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerVerticalEnum;
use Jolicode\WalletKit\Builder\Transit\TransitWalletBuilder;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;
use Jolicode\WalletKit\Exception\UnknownTemplateFieldException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class PassDesignerTemplateTest extends TestCase
{
    use PayloadAssertTrait;

    private const string FIXTURES = __DIR__ . '/../../Fixtures/PassDesigner/';

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    /**
     * @return iterable<string, array{string, PassTypeEnum, PassDesignerVerticalEnum, class-string}>
     */
    public static function templates(): iterable
    {
        yield 'poster generic' => ['PosterGeneric', PassTypeEnum::POSTER_GENERIC, PassDesignerVerticalEnum::GENERIC, GenericWalletBuilder::class];
        yield 'generic' => ['Generic', PassTypeEnum::GENERIC, PassDesignerVerticalEnum::GENERIC, GenericWalletBuilder::class];
        yield 'store card' => ['StoreCard', PassTypeEnum::STORE_CARD, PassDesignerVerticalEnum::LOYALTY, LoyaltyWalletBuilder::class];
        yield 'coupon' => ['Coupon', PassTypeEnum::COUPON, PassDesignerVerticalEnum::OFFER, OfferWalletBuilder::class];
        yield 'event ticket' => ['Event', PassTypeEnum::EVENT_TICKET, PassDesignerVerticalEnum::EVENT_TICKET, EventTicketWalletBuilder::class];
        yield 'air boarding pass' => ['BoardingPass', PassTypeEnum::BOARDING_PASS, PassDesignerVerticalEnum::FLIGHT, FlightWalletBuilder::class];
        yield 'train boarding pass' => ['Train', PassTypeEnum::BOARDING_PASS, PassDesignerVerticalEnum::TRANSIT, TransitWalletBuilder::class];
    }

    /**
     * @param class-string $builderClass
     */
    #[DataProvider('templates')]
    public function testTemplateBuildsForEveryPlatform(string $name, PassTypeEnum $style, PassDesignerVerticalEnum $vertical, string $builderClass): void
    {
        $template = $this->load($name);
        self::assertSame($style, $template->style());
        self::assertSame($vertical, $template->vertical());

        $builder = $template->toBuilder($this->context(), $this->urls());
        self::assertInstanceOf($builderClass, $builder);
        $built = $builder->build();

        // Apple: the template itself, with the context's identity.
        $apple = $built->apple();
        $data = $this->serializer->normalize($apple);
        self::assertIsArray($data);
        self::assertAppleConforms($data);
        self::assertSame($style, $apple->passType);
        self::assertSame('SN-42', $apple->serialNumber);
        self::assertSame('pass.com.example.context', $apple->passTypeIdentifier);
        self::assertEquals($template->pass()->structure, $apple->structure);
        self::assertEquals($template->pass()->barcodes, $apple->barcodes);

        // Google: class and object conform to the discovery schema.
        $pair = $built->google();
        $class = $this->serializer->normalize($pair->issuerClass);
        $object = $this->serializer->normalize($pair->passObject);
        self::assertIsArray($class);
        self::assertIsArray($object);
        self::assertGoogleConformsTo((new \ReflectionClass($pair->issuerClass))->getShortName(), $class);
        self::assertGoogleConformsTo((new \ReflectionClass($pair->passObject))->getShortName(), $object);
        self::assertSame($template->pass()->barcodes[0]->message, $object['barcode']['value'] ?? null);

        // Samsung: the card conforms to the card specifications, required keys included.
        $card = $this->serializer->normalize($built->samsung());
        self::assertIsArray($card);
        self::assertSamsungConforms($card['card']['type'], $card['card']['data'][0]['attributes']);
    }

    public function testFieldValuesPersonalizeEveryPlatform(): void
    {
        $template = $this->load('PosterGeneric');
        $personalized = $template
            ->withFieldValues(['DOG_NAME' => 'Rex', 'LOVES' => 'Tennis balls'])
            ->withFieldValue('DOG_ID', 42, changeMessage: 'New member ID: %@');

        // Immutable: the loaded template keeps its placeholders.
        self::assertSame('Dog name', $template->field('DOG_NAME')->value);
        self::assertSame(42, $personalized->field('DOG_ID')->value);
        self::assertSame('New member ID: %@', $personalized->field('DOG_ID')->changeMessage);

        $built = $personalized->toBuilder($this->context(), $this->urls())->build();
        self::assertSame('Rex', $built->apple()->structure->primaryFields[0]->value);

        $object = $built->google()->passObject;
        self::assertInstanceOf(GenericObject::class, $object);
        self::assertSame('Rex', $object->header?->defaultValue?->value);
        self::assertSame("Stacey's Doggy Day Care", $object->cardTitle?->defaultValue?->value);
        $modules = self::modulesById($object);
        self::assertSame('Tennis balls', $modules['LOVES']['body']);
        self::assertSame('42', $modules['DOG_ID']['body']);
        self::assertArrayNotHasKey('DOG_NAME', $modules, 'The header field is not repeated as a text module.');
    }

    public function testDateFieldValuesAreWrittenInIso8601(): void
    {
        $template = $this->load('Coupon')->withFieldValue('expires', new \DateTimeImmutable('2028-01-15 10:00', new \DateTimeZone('Europe/Paris')));

        self::assertSame('2028-01-15T10:00:00+01:00', $template->field('expires')->value);
    }

    public function testUnknownFieldKeyListsTheKnownOnes(): void
    {
        $this->expectException(UnknownTemplateFieldException::class);
        $this->expectExceptionMessage('The template has no field "DOG". Known field keys: DOG_ID, DOG_NAME, LOVES, hours, footer.');

        $this->load('PosterGeneric')->withFieldValue('DOG', 'Rex');
    }

    public function testBarcodeMessageReplacesEveryPlatformBarcode(): void
    {
        $built = $this->load('PosterGeneric')->withBarcodeMessage('MEMBER-42')->toBuilder($this->context(), $this->urls())->build();

        self::assertSame('MEMBER-42', $built->apple()->barcodes[0]->message);
        self::assertSame('MEMBER-42', $built->apple()->barcodes[0]->altText);
        self::assertSame(BarcodeFormatEnum::PDF417, $built->apple()->barcodes[0]->format);
        self::assertSame('MEMBER-42', $built->google()->passObject->barcode->value ?? null);
    }

    public function testBarcodesCanBeReplaced(): void
    {
        $template = $this->load('Generic')->withBarcodes([new Barcode(null, BarcodeFormatEnum::AZTEC, 'NEW', 'utf-8')]);

        self::assertSame(BarcodeFormatEnum::AZTEC, $template->pass()->barcodes[0]->format);
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $template->withBarcodes([])->withBarcodeMessage('x');
    }

    public function testAppleOnlyKeysAreKeptAndReported(): void
    {
        $template = $this->load('PosterGeneric');
        $apple = $template->toBuilder($this->context(), $this->urls())->build()->apple();

        self::assertSame('pawprint.fill', $apple->logoSymbolName);
        self::assertSame('viewMembership', $apple->featuredActions[0]->type ?? null);
        self::assertSame("Stacey's Doggy Day Care", $apple->structure->footerFields[0]->value ?? null);
        self::assertSame(['labelColor', 'logoSymbolName', 'featuredActions'], $template->unmappedKeys());
        self::assertSame('1.0', $template->designerVersion());
    }

    public function testBuilderSettersAndLaterMutatorsWinOverTheTemplate(): void
    {
        $built = $this->load('PosterGeneric')->toBuilder($this->context(), $this->urls())
            ->withBackgroundColor(Color::fromHex('#000000'))
            ->mutateApple(static function (Pass $pass): void {
                $pass->logoText = 'Overridden';
            })
            ->build();

        self::assertSame('#000000', $built->apple()->backgroundColor?->hex());
        self::assertSame('Overridden', $built->apple()->logoText);
        self::assertSame(PassTypeEnum::POSTER_GENERIC, $built->apple()->passType, 'The template overlay still ran first.');
        self::assertSame('#000000', $built->google()->passObject->hexBackgroundColor?->hex());
    }

    public function testAppleContextTakesTheTemplateIdentity(): void
    {
        $template = $this->load('StoreCard');
        $context = $template->appleContext(new WalletPlatformContext(), 'SERIAL-7');

        self::assertSame('ABCDE12345', $context->apple?->teamIdentifier);
        self::assertSame('pass.com.example.walletkit', $context->apple->passTypeIdentifier);
        self::assertSame('SERIAL-7', $context->apple->serialNumber);
        self::assertSame('Coffee Co.', $context->apple->organizationName);
        self::assertSame('Coffee Co. loyalty card', $context->apple->description);
    }

    public function testLocaleTranslatesGoogleAndSamsungTexts(): void
    {
        $object = $this->load('PosterGeneric')->toBuilder($this->context(), $this->urls(), locale: 'fr')->build()->google()->passObject;
        self::assertInstanceOf(GenericObject::class, $object);

        $modules = self::modulesById($object);
        self::assertSame('N° membre', $modules['DOG_ID']['header']);
        self::assertSame('Adore', $modules['LOVES']['header']);
        self::assertSame('Jouet préféré', $modules['LOVES']['body']);
    }

    public function testUnknownLocaleFails(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('The template has no "de" localization. Available: en, fr.');

        $this->load('PosterGeneric')->toBuilder($this->context(), locale: 'de');
    }

    public function testLocalizationsAndImagesAreReadyForThePackager(): void
    {
        $template = $this->load('PosterGeneric');

        self::assertSame(['MEMBER_ID_LABEL' => 'N° membre', 'LOVES_LABEL' => 'Adore', 'Favorite toy' => 'Jouet préféré'], $template->localizations()['fr']);
        self::assertSame(
            ['background@2x.png', 'background@3x.png', 'fr.lproj/background@2x.png', 'icon@2x.png', 'icon@3x.png', 'primaryLogo@2x.png'],
            array_keys($template->appleImages()->toArray()),
        );
        self::assertStringEndsWith('background@3x.png', (string) $template->imagePath(ApplePassImageEnum::BACKGROUND));
        self::assertNull($template->imagePath(ApplePassImageEnum::STRIP));

        $changed = $template->withImage(ApplePassImageEnum::THUMBNAIL, '/tmp/dog.png', 2)->withoutImage('background');
        self::assertSame(['icon@2x.png', 'icon@3x.png', 'primaryLogo@2x.png', 'thumbnail@2x.png'], array_keys($changed->images()));
        self::assertCount(6, $template->images());
    }

    public function testResolverGetsTheLargestImageOnce(): void
    {
        $calls = [];
        $resolver = new CallableImageUrlResolver(static function (ApplePassImageEnum $image, string $path) use (&$calls): string {
            $calls[] = $image->value . ':' . basename($path);

            return 'https://cdn.example.com/' . $image->value . '.png';
        });

        $built = $this->load('PosterGeneric')->toBuilder($this->context(), $resolver)->build();
        $object = $built->google()->passObject;
        self::assertInstanceOf(GenericObject::class, $object);

        // No logo: the poster's primary logo is the Google logo, its background the hero image; each resolved once.
        self::assertSame(['primaryLogo:primaryLogo@2x.png', 'background:background@3x.png'], $calls);
        self::assertSame('https://cdn.example.com/primaryLogo.png', $object->logo?->sourceUri?->uri);
        self::assertSame('https://cdn.example.com/background.png', $object->heroImage?->sourceUri?->uri);
    }

    public function testWithoutResolverNoImageUrlIsSet(): void
    {
        $object = $this->load('Generic')->toBuilder($this->context(withSamsung: false))->build()->google()->passObject;
        self::assertInstanceOf(GenericObject::class, $object);

        self::assertNull($object->logo);
        self::assertNull($object->heroImage);
    }

    public function testStoreCardCanBeAGiftCard(): void
    {
        $template = $this->load('StoreCard');
        $builder = $template->toBuilder($this->context(), $this->urls(), PassDesignerVerticalEnum::GIFT_CARD);
        self::assertInstanceOf(GiftCardWalletBuilder::class, $builder);

        $built = $builder->build();
        self::assertSame('CR-0000', $built->google()->passObject->cardNumber ?? null);
        self::assertSame('12500000', $built->google()->passObject->balance->micros ?? null);
        self::assertSame(PassTypeEnum::STORE_CARD, $built->apple()->passType);
    }

    public function testStoreCardLoyaltyBalanceAndProgram(): void
    {
        $pair = $this->load('StoreCard')->toBuilder($this->context(), $this->urls())->build()->google();

        self::assertInstanceOf(LoyaltyClass::class, $pair->issuerClass);
        self::assertSame('Coffee Rewards', $pair->issuerClass->programName);
        self::assertSame('CR-0000', $pair->passObject->accountId ?? null);
        self::assertSame('12500000', $pair->passObject->loyaltyPoints->balance->money->micros ?? null);
    }

    public function testFlightWithoutSemanticTagsSuggestsTransit(): void
    {
        $pass = $this->load('BoardingPass')->pass();
        $pass->semantics = null;
        $template = PassDesignerTemplate::fromPass($pass, $this->load('BoardingPass')->images());

        try {
            $template->toBuilder($this->context(), $this->urls());
            self::fail('A flight without semantic tags must not build.');
        } catch (InvalidPassDesignerTemplateException $e) {
            self::assertStringContainsString('airlineCode, flightNumber, departureAirportCode, destinationAirportCode, passengerName', $e->getMessage());
            self::assertStringContainsString('PassDesignerVerticalEnum::TRANSIT', $e->getMessage());
        }

        $pair = $template->toBuilder($this->context(), $this->urls(), PassDesignerVerticalEnum::TRANSIT)->build()->google();
        self::assertInstanceOf(TransitClass::class, $pair->issuerClass);
        self::assertInstanceOf(TransitObject::class, $pair->passObject);
        self::assertNull($pair->passObject->ticketLeg, 'Without semantic tags there is no departure time, and Google rejects a leg without one.');
    }

    public function testTrainRouteComesFromThePrimaryFields(): void
    {
        $object = $this->load('Train')->toBuilder($this->context(), $this->urls())->build()->google()->passObject;

        self::assertSame('Paris', $object->ticketLeg->originName->defaultValue->value ?? null);
        self::assertSame('Lyon', $object->ticketLeg->destinationName->defaultValue->value ?? null);
        self::assertSame('2027-03-01T08:00:00', $object->ticketLeg->departureDateTime ?? null);
        self::assertSame('RAIL', $this->load('Train')->toBuilder($this->context(), $this->urls())->build()->google()->issuerClass->transitType->value ?? null);
    }

    public function testFromPassRejectsUnknownImageNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PassDesignerTemplate::fromPass($this->load('Generic')->pass(), ['banner@2x.png' => '/tmp/x.png']);
    }

    /**
     * @return array<string, array{header: ?string, body: ?string}> text modules by id
     */
    private static function modulesById(GenericObject $object): array
    {
        $modules = [];
        foreach ($object->textModulesData ?? [] as $module) {
            $modules[(string) $module->id] = ['header' => $module->header, 'body' => $module->body];
        }

        return $modules;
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

    private function context(bool $withSamsung = true): WalletPlatformContext
    {
        $context = (new WalletPlatformContext())
            ->withApple(
                teamIdentifier: 'TEAM123456',
                passTypeIdentifier: 'pass.com.example.context',
                serialNumber: 'SN-42',
                organizationName: 'Context Org',
                description: 'Context description',
            )
            ->withGoogle(classId: '3388000000012345.class', objectId: '3388000000012345.object');

        return $withSamsung ? $context->withSamsung(
            refId: 'ref-1',
            appLinkLogo: 'https://example.com/app-logo.png',
            appLinkName: 'Example App',
            appLinkData: 'https://example.com/app',
            providerName: 'Example Provider',
        ) : $context;
    }
}
