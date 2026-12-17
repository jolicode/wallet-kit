<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\ConfirmationCodeLabelEnum;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\DoorsOpenLabelEnum;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventDateTime;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventSeat;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketObject;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventVenue;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\GateLabelEnum;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\RowLabelEnum;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\SeatLabelEnum;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\SectionLabelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeRenderEncodingEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GoogleDateTime;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GroupingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LinksModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MessageTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Android\Model\Shared\PassConstraints;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ScreenshotEligibilityEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimationTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TimeInterval;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class EventTicketNormalizerTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testEventTicketPass(): void
    {
        $class = new EventTicketClass(
            id: 'event-class-1',
            issuerName: 'Concert Venue',
            eventName: new LocalizedString(new TranslatedString('en', 'Rock Concert 2025')),
            reviewStatus: ReviewStatusEnum::APPROVED,
            eventId: 'EVT-001',
            hexBackgroundColor: Color::fromHex('#1A1A2E'),
            countryCode: 'US',
            logo: new Image(new ImageUri('https://example.com/logo.png')),
            heroImage: new Image(new ImageUri('https://example.com/hero.png')),
            venue: new EventVenue(
                name: new LocalizedString(new TranslatedString('en', 'Madison Square Garden')),
                address: new LocalizedString(new TranslatedString('en', '4 Pennsylvania Plaza, New York, NY 10001')),
            ),
            dateTime: new EventDateTime(
                start: '2025-07-20T20:00:00-04:00',
                end: '2025-07-20T23:00:00-04:00',
                doorsOpen: '2025-07-20T19:00:00-04:00',
                doorsOpenLabel: DoorsOpenLabelEnum::DOORS_OPEN,
            ),
            finePrint: new LocalizedString(new TranslatedString('en', 'No refunds. No exchanges.')),
            confirmationCodeLabel: ConfirmationCodeLabelEnum::ORDER_NUMBER,
            customSeatLabel: new LocalizedString(new TranslatedString('en', 'Your Seat')),
            enableSmartTap: true,
            securityAnimation: new SecurityAnimation(SecurityAnimationTypeEnum::FOIL_SHIMMER),
            messages: [new Message('Event Info', 'Doors open at 7 PM', 'msg-1', MessageTypeEnum::TEXT_AND_NOTIFY)],
            textModulesData: [new TextModuleData('Info', 'Bring valid ID', 'text-1')],
            linksModuleData: new LinksModuleData([new Uri('https://venue.com', 'Venue Website', null, 'uri-1')]),
        );

        $object = new EventTicketObject(
            id: 'event-object-1',
            classId: 'event-class-1',
            state: StateEnum::ACTIVE,
            seatInfo: new EventSeat(
                seat: new LocalizedString(new TranslatedString('en', '42A')),
                row: new LocalizedString(new TranslatedString('en', 'R')),
                section: new LocalizedString(new TranslatedString('en', 'Floor')),
                gate: new LocalizedString(new TranslatedString('en', 'Gate 3')),
            ),
            reservationInfo: new EventReservationInfo('CONF-12345'),
            ticketHolderName: 'John Doe',
            ticketNumber: 'TKT-001',
            ticketType: new LocalizedString(new TranslatedString('en', 'VIP')),
            faceValue: new Money('15000000', 'USD'),
            groupingInfo: new GroupingInfo('event-group', 1),
            barcode: new Barcode(BarcodeTypeEnum::QR_CODE, 'EVT1234567890', 'Event Ticket', BarcodeRenderEncodingEnum::UTF_8),
            messages: [new Message('Reminder', 'Concert is tomorrow!', 'msg-1')],
            validTimeInterval: new TimeInterval(new GoogleDateTime('2025-07-20T00:00:00Z'), new GoogleDateTime('2025-07-21T00:00:00Z')),
            heroImage: new Image(new ImageUri('https://example.com/hero.png')),
            passConstraints: new PassConstraints(ScreenshotEligibilityEnum::ELIGIBLE),
        );

        $classData = $this->serializer->normalize($class);

        self::assertGoogleConformsTo('EventTicketClass', $classData);
        $objectData = $this->serializer->normalize($object);
        self::assertGoogleConformsTo('EventTicketObject', $objectData);

        self::assertSame('event-class-1', $classData['id']);
        self::assertSame('Rock Concert 2025', $classData['eventName']['defaultValue']['value']);
        self::assertSame('Madison Square Garden', $classData['venue']['name']['defaultValue']['value']);
        self::assertSame('2025-07-20T20:00:00-04:00', $classData['dateTime']['start']);
        self::assertSame('DOORS_OPEN', $classData['dateTime']['doorsOpenLabel']);
        self::assertSame('No refunds. No exchanges.', $classData['finePrint']['defaultValue']['value']);
        self::assertSame('ORDER_NUMBER', $classData['confirmationCodeLabel']);

        self::assertSame('event-object-1', $objectData['id']);
        self::assertSame('42A', $objectData['seatInfo']['seat']['defaultValue']['value']);
        self::assertSame('CONF-12345', $objectData['reservationInfo']['confirmationCode']);
        self::assertSame('John Doe', $objectData['ticketHolderName']);
        self::assertSame('15000000', $objectData['faceValue']['micros']);
        self::assertSame('QR_CODE', $objectData['barcode']['type']);
    }

    public function testEventTicketClassTemplateInfo(): void
    {
        $class = new EventTicketClass(
            id: 'event-class-tpl',
            issuerName: 'Venue',
            eventName: new LocalizedString(new TranslatedString('en', 'Concert')),
            reviewStatus: ReviewStatusEnum::APPROVED,
            seatLabel: SeatLabelEnum::SEAT,
            rowLabel: RowLabelEnum::ROW,
            sectionLabel: SectionLabelEnum::THEATER,
            gateLabel: GateLabelEnum::DOOR,
            classTemplateInfo: new ClassTemplateInfo(),
        );

        $data = $this->serializer->normalize($class);

        self::assertSame('SEAT', $data['seatLabel']);
        self::assertSame('ROW', $data['rowLabel']);
        self::assertSame('THEATER', $data['sectionLabel']);
        self::assertSame('DOOR', $data['gateLabel']);
        self::assertEquals(new \ArrayObject(), $data['classTemplateInfo'], 'an empty object, {} in JSON');
    }
}
