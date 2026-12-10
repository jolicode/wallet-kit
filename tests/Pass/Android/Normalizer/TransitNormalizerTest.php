<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeRenderEncodingEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\DateFormatEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldReference;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldSelector;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FirstRowOption;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GroupingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ListTemplateOverride;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MessageTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Android\Model\Shared\PassConstraints;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ScreenshotEligibilityEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TransitOptionEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Android\Model\Transit\ActivationOptions;
use Jolicode\WalletKit\Pass\Android\Model\Transit\ActivationStateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\ActivationStatus;
use Jolicode\WalletKit\Pass\Android\Model\Transit\ConcessionCategoryEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\DeviceContext;
use Jolicode\WalletKit\Pass\Android\Model\Transit\FareClassEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\PassengerTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\PurchaseDetails;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketCost;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketLeg;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketRestrictions;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketSeat;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class TransitNormalizerTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testTransitPass(): void
    {
        $class = new TransitClass(
            id: 'transit-class-1',
            issuerName: 'Metro Transit',
            reviewStatus: ReviewStatusEnum::APPROVED,
            transitType: TransitTypeEnum::RAIL,
            localizedIssuerName: new LocalizedString(new TranslatedString('en', 'Metro Transit')),
            transitOperatorName: new LocalizedString(new TranslatedString('en', 'Metro Rail')),
            logo: new Image(new ImageUri('https://example.com/metro-logo.png')),
            hexBackgroundColor: Color::fromHex('#004D40'),
            countryCode: 'US',
            heroImage: new Image(new ImageUri('https://example.com/metro-hero.png')),
            enableSingleLegItinerary: true,
            messages: [new Message('Service Alert', 'Delays on Line 3', 'msg-1', MessageTypeEnum::TEXT_AND_NOTIFY)],
        );

        $ticketSeat = new TicketSeat(
            fareClass: FareClassEnum::FIRST,
            coach: '3',
            seat: '12A',
            seatAssignment: new LocalizedString(new TranslatedString('en', 'Coach 3, Seat 12A')),
        );

        $ticketLeg = new TicketLeg(
            originStationCode: 'UNION',
            originName: new LocalizedString(new TranslatedString('en', 'Union Station')),
            destinationStationCode: 'GRAND',
            destinationName: new LocalizedString(new TranslatedString('en', 'Grand Central')),
            departureDateTime: '2025-09-10T08:30:00',
            arrivalDateTime: '2025-09-10T11:45:00',
            fareName: new LocalizedString(new TranslatedString('en', 'Peak Single')),
            carriage: '3',
            platform: '5A',
            zone: 'Zone 1',
            ticketSeat: $ticketSeat,
            transitOperatorName: new LocalizedString(new TranslatedString('en', 'Metro Rail')),
        );

        $ticketCost = new TicketCost(
            faceValue: new Money('2500000', 'USD'),
            purchasePrice: new Money('2250000', 'USD'),
            discountMessage: new LocalizedString(new TranslatedString('en', '10% off')),
        );

        $purchaseDetails = new PurchaseDetails(
            purchaseReceiptNumber: 'RCP-001',
            purchaseDateTime: '2025-09-01T14:00:00Z',
            accountId: 'ACC-12345',
            confirmationCode: 'TRNST-001',
            ticketCost: $ticketCost,
        );

        $ticketRestrictions = new TicketRestrictions(
            routeRestrictions: new LocalizedString(new TranslatedString('en', 'Valid on express trains only')),
            timeRestrictions: new LocalizedString(new TranslatedString('en', 'Peak hours only')),
        );

        $object = new TransitObject(
            id: 'transit-object-1',
            classId: 'transit-class-1',
            state: StateEnum::ACTIVE,
            tripType: TripTypeEnum::ONE_WAY,
            ticketNumber: 'TKT-METRO-001',
            passengerType: PassengerTypeEnum::SINGLE_PASSENGER,
            passengerNames: 'John Doe',
            tripId: 'TRIP-001',
            ticketStatus: TicketStatusEnum::USED,
            concessionCategory: ConcessionCategoryEnum::ADULT,
            ticketRestrictions: $ticketRestrictions,
            purchaseDetails: $purchaseDetails,
            ticketLeg: $ticketLeg,
            ticketLegs: [$ticketLeg],
            hexBackgroundColor: Color::fromHex('#004D40'),
            barcode: new Barcode(BarcodeTypeEnum::QR_CODE, 'TRANSIT001', 'Metro Ticket', BarcodeRenderEncodingEnum::UTF_8),
            activationStatus: new ActivationStatus(ActivationStateEnum::ACTIVATED),
            heroImage: new Image(new ImageUri('https://example.com/metro-hero.png')),
            groupingInfo: new GroupingInfo('transit-group', 1),
            passConstraints: new PassConstraints(ScreenshotEligibilityEnum::ELIGIBLE),
        );

        $classData = $this->serializer->normalize($class);

        self::assertGoogleConformsTo('TransitClass', $classData);
        $objectData = $this->serializer->normalize($object);
        self::assertGoogleConformsTo('TransitObject', $objectData);

        self::assertSame('transit-class-1', $classData['id']);
        self::assertSame('RAIL', $classData['transitType']);
        self::assertSame('Metro Transit', $classData['issuerName']);

        self::assertSame('transit-object-1', $objectData['id']);
        self::assertSame('ONE_WAY', $objectData['tripType']);
        self::assertSame('TKT-METRO-001', $objectData['ticketNumber']);
        self::assertSame('SINGLE_PASSENGER', $objectData['passengerType']);
        self::assertSame('UNION', $objectData['ticketLeg']['originStationCode']);
        self::assertSame('FIRST', $objectData['ticketLeg']['ticketSeat']['fareClass']);
        self::assertSame('12A', $objectData['ticketLeg']['ticketSeat']['seat']);
        self::assertSame('2500000', $objectData['purchaseDetails']['ticketCost']['faceValue']['micros']);
        self::assertSame('Valid on express trains only', $objectData['ticketRestrictions']['routeRestrictions']['defaultValue']['value']);
        self::assertSame('ACTIVATED', $objectData['activationStatus']['state']);
        self::assertSame('QR_CODE', $objectData['barcode']['type']);
    }

    public function testTransitCustomLabelsActivationAndTemplate(): void
    {
        $class = new TransitClass(
            id: 'transit-class-labels',
            issuerName: 'Metro Transit',
            reviewStatus: ReviewStatusEnum::APPROVED,
            transitType: TransitTypeEnum::BUS,
            customCarriageLabel: new LocalizedString(new TranslatedString('en', 'customCarriageLabel')),
            customCoachLabel: new LocalizedString(new TranslatedString('en', 'customCoachLabel')),
            customConcessionCategoryLabel: new LocalizedString(new TranslatedString('en', 'customConcessionCategoryLabel')),
            customConfirmationCodeLabel: new LocalizedString(new TranslatedString('en', 'customConfirmationCodeLabel')),
            customDiscountMessageLabel: new LocalizedString(new TranslatedString('en', 'customDiscountMessageLabel')),
            customFareClassLabel: new LocalizedString(new TranslatedString('en', 'customFareClassLabel')),
            customFareNameLabel: new LocalizedString(new TranslatedString('en', 'customFareNameLabel')),
            customOtherRestrictionsLabel: new LocalizedString(new TranslatedString('en', 'customOtherRestrictionsLabel')),
            customPlatformLabel: new LocalizedString(new TranslatedString('en', 'customPlatformLabel')),
            customPurchaseFaceValueLabel: new LocalizedString(new TranslatedString('en', 'customPurchaseFaceValueLabel')),
            customPurchasePriceLabel: new LocalizedString(new TranslatedString('en', 'customPurchasePriceLabel')),
            customPurchaseReceiptNumberLabel: new LocalizedString(new TranslatedString('en', 'customPurchaseReceiptNumberLabel')),
            customRouteRestrictionsDetailsLabel: new LocalizedString(new TranslatedString('en', 'customRouteRestrictionsDetailsLabel')),
            customRouteRestrictionsLabel: new LocalizedString(new TranslatedString('en', 'customRouteRestrictionsLabel')),
            customSeatLabel: new LocalizedString(new TranslatedString('en', 'customSeatLabel')),
            customTicketNumberLabel: new LocalizedString(new TranslatedString('en', 'customTicketNumberLabel')),
            customTimeRestrictionsLabel: new LocalizedString(new TranslatedString('en', 'customTimeRestrictionsLabel')),
            customTransitTerminusNameLabel: new LocalizedString(new TranslatedString('en', 'customTransitTerminusNameLabel')),
            customZoneLabel: new LocalizedString(new TranslatedString('en', 'customZoneLabel')),
            watermark: new Image(new ImageUri('https://example.com/watermark.png')),
            activationOptions: new ActivationOptions('https://example.com/activate', true),
            classTemplateInfo: new ClassTemplateInfo(
                listTemplateOverride: new ListTemplateOverride(
                    firstRowOption: new FirstRowOption(transitOption: TransitOptionEnum::ORIGIN_AND_DESTINATION_NAMES),
                    secondRowOption: new FieldSelector([new FieldReference('object.ticketLeg.departureDateTime', DateFormatEnum::DATE_TIME)]),
                ),
            ),
        );

        $object = new TransitObject(
            id: 'transit-object-device',
            classId: 'transit-class-labels',
            state: StateEnum::ACTIVE,
            tripType: TripTypeEnum::ONE_WAY,
            deviceContext: new DeviceContext('device-token-123'),
        );

        $classData = $this->serializer->normalize($class);
        $objectData = $this->serializer->normalize($object);

        foreach (['customCarriageLabel', 'customCoachLabel', 'customConcessionCategoryLabel', 'customConfirmationCodeLabel', 'customDiscountMessageLabel', 'customFareClassLabel', 'customFareNameLabel', 'customOtherRestrictionsLabel', 'customPlatformLabel', 'customPurchaseFaceValueLabel', 'customPurchasePriceLabel', 'customPurchaseReceiptNumberLabel', 'customRouteRestrictionsDetailsLabel', 'customRouteRestrictionsLabel', 'customSeatLabel', 'customTicketNumberLabel', 'customTimeRestrictionsLabel', 'customTransitTerminusNameLabel', 'customZoneLabel'] as $label) {
            self::assertSame(['defaultValue' => ['language' => 'en', 'value' => $label]], $classData[$label], $label);
        }
        self::assertSame(['sourceUri' => ['uri' => 'https://example.com/watermark.png']], $classData['watermark']);
        self::assertSame(['activationUrl' => 'https://example.com/activate', 'allowReactivation' => true], $classData['activationOptions']);
        self::assertSame([
            'listTemplateOverride' => [
                'firstRowOption' => ['transitOption' => 'ORIGIN_AND_DESTINATION_NAMES'],
                'secondRowOption' => ['fields' => [['fieldPath' => 'object.ticketLeg.departureDateTime', 'dateFormat' => 'DATE_TIME']]],
            ],
        ], $classData['classTemplateInfo']);
        self::assertSame(['deviceToken' => 'device-token-123'], $objectData['deviceContext']);
    }
}
