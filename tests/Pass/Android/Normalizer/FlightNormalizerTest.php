<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingPolicy;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingDoorEnum;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingPolicyEnum;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightObject;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FrequentFlyerInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\SeatClassPolicyEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeRenderEncodingEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeSectionDetail;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardBarcodeSectionDetails;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowThreeItems;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTwoItems;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardTemplateOverride;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\DateFormatEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\DetailsItemInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\DetailsTemplateOverride;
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
use Jolicode\WalletKit\Pass\Android\Model\Shared\PredefinedItemEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TemplateItem;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class FlightNormalizerTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testFlightPass(): void
    {
        $carrier = new FlightCarrier(
            carrierIataCode: 'AF',
            airlineName: new LocalizedString(new TranslatedString('en', 'Air France')),
            airlineLogo: new Image(new ImageUri('https://example.com/af-logo.png')),
        );

        $flightHeader = new FlightHeader(
            carrier: $carrier,
            flightNumber: '123',
            flightNumberDisplayOverride: 'AF 123',
        );

        $origin = new AirportInfo(
            airportIataCode: 'CDG',
            airportNameOverride: new LocalizedString(new TranslatedString('en', 'Paris Charles de Gaulle')),
            terminal: '2E',
            gate: 'K32',
        );

        $destination = new AirportInfo(
            airportIataCode: 'JFK',
            airportNameOverride: new LocalizedString(new TranslatedString('en', 'New York JFK')),
            terminal: '1',
            gate: 'B21',
        );

        $class = new FlightClass(
            id: 'flight-class-1',
            issuerName: 'Air France',
            reviewStatus: ReviewStatusEnum::APPROVED,
            origin: $origin,
            destination: $destination,
            flightHeader: $flightHeader,
            localScheduledDepartureDateTime: '2025-08-15T10:00',
            localScheduledArrivalDateTime: '2025-08-15T14:30',
            localBoardingDateTime: '2025-08-15T09:30',
            flightStatus: FlightStatusEnum::SCHEDULED,
            boardingAndSeatingPolicy: new BoardingAndSeatingPolicy(
                boardingPolicy: BoardingPolicyEnum::ZONE_BASED,
                seatClassPolicy: SeatClassPolicyEnum::CABIN_BASED,
            ),
            hexBackgroundColor: Color::fromHex('#003366'),
            countryCode: 'FR',
            heroImage: new Image(new ImageUri('https://example.com/flight-hero.png')),
            messages: [new Message('Flight Update', 'Gate changed to K32', 'msg-1', MessageTypeEnum::TEXT_AND_NOTIFY)],
        );

        $reservationInfo = new ReservationInfo(
            confirmationCode: 'ABC123',
            eticketNumber: '0571234567890',
            frequentFlyerInfo: new FrequentFlyerInfo(
                frequentFlyerProgramName: new LocalizedString(new TranslatedString('en', 'Flying Blue')),
                frequentFlyerNumber: 'FB123456',
            ),
        );

        $boardingInfo = new BoardingAndSeatingInfo(
            boardingGroup: 'Group 2',
            seatNumber: '14A',
            seatClass: 'Economy',
            boardingDoor: BoardingDoorEnum::FRONT,
            sequenceNumber: '042',
        );

        $object = new FlightObject(
            id: 'flight-object-1',
            classId: 'flight-class-1',
            state: StateEnum::ACTIVE,
            passengerName: 'DUPONT/JEAN',
            reservationInfo: $reservationInfo,
            boardingAndSeatingInfo: $boardingInfo,
            barcode: new Barcode(BarcodeTypeEnum::QR_CODE, 'M1DUPONT/JEAN  ABC123 CDGJFK AF 0123', null, BarcodeRenderEncodingEnum::UTF_8),
            hexBackgroundColor: Color::fromHex('#003366'),
            heroImage: new Image(new ImageUri('https://example.com/flight-hero.png')),
            groupingInfo: new GroupingInfo('flight-group', 1),
        );

        $classData = $this->serializer->normalize($class);

        self::assertGoogleConformsTo('FlightClass', $classData);
        $objectData = $this->serializer->normalize($object);
        self::assertGoogleConformsTo('FlightObject', $objectData);

        self::assertSame('flight-class-1', $classData['id']);
        self::assertSame('CDG', $classData['origin']['airportIataCode']);
        self::assertSame('JFK', $classData['destination']['airportIataCode']);
        self::assertSame('AF', $classData['flightHeader']['carrier']['carrierIataCode']);
        self::assertSame('123', $classData['flightHeader']['flightNumber']);
        self::assertSame('SCHEDULED', $classData['flightStatus']);
        self::assertArrayNotHasKey('boardingPolicy', $classData);
        self::assertSame('ZONE_BASED', $classData['boardingAndSeatingPolicy']['boardingPolicy']);
        self::assertSame('CABIN_BASED', $classData['boardingAndSeatingPolicy']['seatClassPolicy']);

        self::assertSame('flight-object-1', $objectData['id']);
        self::assertSame('DUPONT/JEAN', $objectData['passengerName']);
        self::assertSame('ABC123', $objectData['reservationInfo']['confirmationCode']);
        self::assertSame('FB123456', $objectData['reservationInfo']['frequentFlyerInfo']['frequentFlyerNumber']);
        self::assertSame('14A', $objectData['boardingAndSeatingInfo']['seatNumber']);
        self::assertSame('FRONT', $objectData['boardingAndSeatingInfo']['boardingDoor']);
    }

    public function testFlightClassTemplateInfoAndNewFields(): void
    {
        $field = static fn (string $path, ?DateFormatEnum $format = null): FieldSelector => new FieldSelector([new FieldReference($path, $format)]);

        $class = new FlightClass(
            id: 'flight-class-tpl',
            issuerName: 'Air France',
            reviewStatus: ReviewStatusEnum::APPROVED,
            origin: new AirportInfo(airportIataCode: 'CDG'),
            destination: new AirportInfo(airportIataCode: 'JFK'),
            flightHeader: new FlightHeader(
                carrier: new FlightCarrier(carrierIataCode: 'AF', carrierIcaoCode: 'AFR'),
                flightNumber: '123',
            ),
            homepageUri: new Uri('https://example.com'),
            boardingAndSeatingPolicy: new BoardingAndSeatingPolicy(BoardingPolicyEnum::GROUP_BASED, SeatClassPolicyEnum::CLASS_BASED),
            classTemplateInfo: new ClassTemplateInfo(
                cardBarcodeSectionDetails: new CardBarcodeSectionDetails(
                    firstTopDetail: new BarcodeSectionDetail($field('object.boardingAndSeatingInfo.seatNumber')),
                    firstBottomDetail: new BarcodeSectionDetail($field('object.reservationInfo.confirmationCode')),
                    secondTopDetail: new BarcodeSectionDetail($field('object.boardingAndSeatingInfo.boardingGroup')),
                ),
                cardTemplateOverride: new CardTemplateOverride([
                    new CardRowTemplateInfo(twoItems: new CardRowTwoItems(
                        new TemplateItem(predefinedItem: PredefinedItemEnum::FLIGHT_NUMBER_AND_OPERATING_FLIGHT_NUMBER),
                        new TemplateItem($field('class.localBoardingDateTime', DateFormatEnum::TIME_ONLY)),
                    )),
                    new CardRowTemplateInfo(threeItems: new CardRowThreeItems(
                        new TemplateItem($field('object.boardingAndSeatingInfo.seatClass')),
                        new TemplateItem($field('class.origin.terminal'), $field('class.origin.gate')),
                        new TemplateItem($field('object.boardingAndSeatingInfo.boardingGroup')),
                    )),
                ]),
                detailsTemplateOverride: new DetailsTemplateOverride([
                    new DetailsItemInfo(new TemplateItem(predefinedItem: PredefinedItemEnum::FREQUENT_FLYER_PROGRAM_NAME_AND_NUMBER)),
                ]),
                listTemplateOverride: new ListTemplateOverride(
                    firstRowOption: new FirstRowOption(fieldOption: $field('class.flightHeader.flightNumber')),
                    secondRowOption: $field('class.localScheduledDepartureDateTime', DateFormatEnum::DATE_TIME_YEAR),
                ),
            ),
        );

        $data = $this->serializer->normalize($class);

        self::assertSame('AFR', $data['flightHeader']['carrier']['carrierIcaoCode']);
        self::assertSame(['uri' => 'https://example.com'], $data['homepageUri']);
        self::assertSame(['boardingPolicy' => 'GROUP_BASED', 'seatClassPolicy' => 'CLASS_BASED'], $data['boardingAndSeatingPolicy']);
        self::assertSame([
            'cardBarcodeSectionDetails' => [
                'firstTopDetail' => ['fieldSelector' => ['fields' => [['fieldPath' => 'object.boardingAndSeatingInfo.seatNumber']]]],
                'firstBottomDetail' => ['fieldSelector' => ['fields' => [['fieldPath' => 'object.reservationInfo.confirmationCode']]]],
                'secondTopDetail' => ['fieldSelector' => ['fields' => [['fieldPath' => 'object.boardingAndSeatingInfo.boardingGroup']]]],
            ],
            'cardTemplateOverride' => [
                'cardRowTemplateInfos' => [
                    ['twoItems' => [
                        'startItem' => ['predefinedItem' => 'FLIGHT_NUMBER_AND_OPERATING_FLIGHT_NUMBER'],
                        'endItem' => ['firstValue' => ['fields' => [['fieldPath' => 'class.localBoardingDateTime', 'dateFormat' => 'TIME_ONLY']]]],
                    ]],
                    ['threeItems' => [
                        'startItem' => ['firstValue' => ['fields' => [['fieldPath' => 'object.boardingAndSeatingInfo.seatClass']]]],
                        'middleItem' => [
                            'firstValue' => ['fields' => [['fieldPath' => 'class.origin.terminal']]],
                            'secondValue' => ['fields' => [['fieldPath' => 'class.origin.gate']]],
                        ],
                        'endItem' => ['firstValue' => ['fields' => [['fieldPath' => 'object.boardingAndSeatingInfo.boardingGroup']]]],
                    ]],
                ],
            ],
            'detailsTemplateOverride' => [
                'detailsItemInfos' => [
                    ['item' => ['predefinedItem' => 'FREQUENT_FLYER_PROGRAM_NAME_AND_NUMBER']],
                ],
            ],
            'listTemplateOverride' => [
                'firstRowOption' => ['fieldOption' => ['fields' => [['fieldPath' => 'class.flightHeader.flightNumber']]]],
                'secondRowOption' => ['fields' => [['fieldPath' => 'class.localScheduledDepartureDateTime', 'dateFormat' => 'DATE_TIME_YEAR']]],
            ],
        ], $data['classTemplateInfo']);
    }
}
