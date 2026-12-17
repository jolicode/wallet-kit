<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Apple\Model\DataDetectorTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\Seat;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\WifiNetwork;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassDateInformation;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImage;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImages;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImageUrlEntry;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassUrls;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformationEntry;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformationEntryTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Normalizer\BarcodeNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\BeaconNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\FieldNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\LocationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\NfcNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\PassNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\PassStructureNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\RelevantDateNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagsNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\CurrencyAmountNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\EventDateInfoNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\PersonNameComponentsNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\SeatNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\SemanticLocationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\WifiNetworkNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassDateInformationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassImageNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassImagesNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassImageUrlEntryNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassUrlsNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformationEntryNormalizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * Covers the iOS 17/18/26 pass.json keys (poster event tickets, boarding pass services, upcoming pass information…).
 */
final class PassExtendedKeysNormalizerTest extends TestCase
{
    private const POSTER_URL_KEYS = [
        'accessibilityURL', 'addOnURL', 'bagPolicyURL', 'contactVenueEmail', 'contactVenuePhoneNumber',
        'contactVenueWebsite', 'directionsInformationURL', 'merchandiseURL', 'orderFoodURL',
        'parkingInformationURL', 'purchaseParkingURL', 'sellURL', 'transferURL', 'transitInformationURL',
    ];

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new Serializer([
            new PassNormalizer(),
            new PassStructureNormalizer(),
            new FieldNormalizer(),
            new BarcodeNormalizer(),
            new NfcNormalizer(),
            new LocationNormalizer(),
            new BeaconNormalizer(),
            new RelevantDateNormalizer(),
            new SemanticTagsNormalizer(),
            new SeatNormalizer(),
            new PersonNameComponentsNormalizer(),
            new CurrencyAmountNormalizer(),
            new SemanticLocationNormalizer(),
            new EventDateInfoNormalizer(),
            new WifiNetworkNormalizer(),
            new UpcomingPassInformationEntryNormalizer(),
            new UpcomingPassDateInformationNormalizer(),
            new UpcomingPassUrlsNormalizer(),
            new UpcomingPassImagesNormalizer(),
            new UpcomingPassImageNormalizer(),
            new UpcomingPassImageUrlEntryNormalizer(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalize(object $object): array
    {
        $data = $this->serializer->normalize($object);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, string>
     */
    private function valuesFor(array $keys): array
    {
        return array_combine($keys, array_map(static fn (string $key): string => 'value-' . $key, $keys));
    }

    private function minimalPass(mixed ...$args): Pass
    {
        return new Pass(
            'Desc',
            'Org',
            'TEAMID',
            'pass.com.example',
            1,
            'SN-1',
            PassTypeEnum::EVENT_TICKET,
            new PassStructure(),
            ...$args,
        );
    }

    public function testNewTopLevelKeysAreOmittedWhenNull(): void
    {
        $data = $this->normalize($this->minimalPass());

        self::assertSame(
            ['formatVersion', 'passTypeIdentifier', 'serialNumber', 'teamIdentifier', 'organizationName', 'description', 'eventTicket'],
            array_keys($data),
        );
    }

    public function testPosterEventTicketKeys(): void
    {
        $data = $this->normalize($this->minimalPass(
            auxiliaryStoreIdentifiers: [123456789, 987654321],
            eventLogoText: 'Live!',
            footerBackgroundColor: Color::fromRgb(100, 10, 110),
            suppressHeaderDarkening: true,
            useAutomaticColors: false,
        ));

        self::assertSame([123456789, 987654321], $data['auxiliaryStoreIdentifiers']);
        self::assertSame('Live!', $data['eventLogoText']);
        self::assertSame('rgb(100, 10, 110)', $data['footerBackgroundColor']);
        self::assertTrue($data['suppressHeaderDarkening']);
        self::assertFalse($data['useAutomaticColors']);
    }

    public function testTopLevelUrlAndContactKeys(): void
    {
        $args = $this->valuesFor(self::POSTER_URL_KEYS);
        $data = $this->normalize($this->minimalPass(...$args));

        self::assertEquals($args, array_intersect_key($data, $args));
    }

    public function testUpcomingPassInformation(): void
    {
        $urls = $this->valuesFor(self::POSTER_URL_KEYS);
        $data = $this->normalize($this->minimalPass(
            upcomingPassInformation: [
                new UpcomingPassInformationEntry(
                    identifier: 'evt-1',
                    name: 'Opening night',
                    type: UpcomingPassInformationEntryTypeEnum::EVENT,
                    isActive: true,
                    dateInformation: new UpcomingPassDateInformation(
                        date: '2026-12-20T20:00:00+01:00',
                        ignoreTimeComponents: false,
                        isAllDay: false,
                        isUnannounced: false,
                        isUndetermined: true,
                        timeZone: 'Europe/Paris',
                    ),
                    semantics: new SemanticTags(eventName: 'Opening night', venueDoorsOpenDate: '2026-12-20T19:00:00+01:00'),
                    urls: new UpcomingPassUrls(...$urls),
                    images: new UpcomingPassImages(
                        headerImage: new UpcomingPassImage(
                            urls: [new UpcomingPassImageUrlEntry(url: 'https://cdn.example.com/header@2x.png', sha256: 'abc123', scale: 2.0, size: 1024)],
                            reuseExisting: false,
                        ),
                        venueMap: new UpcomingPassImage(reuseExisting: true),
                    ),
                    backFields: [new Field(key: 'info', value: 'Doors at 7pm')],
                    additionalInfoFields: [new Field(key: 'extra', value: 'No re-entry')],
                    auxiliaryStoreIdentifiers: [42],
                ),
                new UpcomingPassInformationEntry(identifier: 'evt-2', name: 'Closing night'),
            ],
        ));

        self::assertCount(2, $data['upcomingPassInformation']);
        $entry = $data['upcomingPassInformation'][0];

        self::assertSame('evt-1', $entry['identifier']);
        self::assertSame('Opening night', $entry['name']);
        self::assertSame('event', $entry['type']);
        self::assertTrue($entry['isActive']);
        self::assertSame([
            'date' => '2026-12-20T20:00:00+01:00',
            'ignoreTimeComponents' => false,
            'isAllDay' => false,
            'isUnannounced' => false,
            'isUndetermined' => true,
            'timeZone' => 'Europe/Paris',
        ], $entry['dateInformation']);
        self::assertSame(['eventName' => 'Opening night', 'venueDoorsOpenDate' => '2026-12-20T19:00:00+01:00'], $entry['semantics']);
        self::assertSame($urls, $entry['URLs']);
        self::assertSame([
            'headerImage' => [
                'URLs' => [['URL' => 'https://cdn.example.com/header@2x.png', 'SHA256' => 'abc123', 'scale' => 2.0, 'size' => 1024]],
                'reuseExisting' => false,
            ],
            'venueMap' => ['reuseExisting' => true],
        ], $entry['images']);
        self::assertSame([['key' => 'info', 'value' => 'Doors at 7pm']], $entry['backFields']);
        self::assertSame([['key' => 'extra', 'value' => 'No re-entry']], $entry['additionalInfoFields']);
        self::assertSame([42], $entry['auxiliaryStoreIdentifiers']);

        self::assertSame(['identifier' => 'evt-2', 'name' => 'Closing night', 'type' => 'event'], $data['upcomingPassInformation'][1]);
    }

    public function testFieldDataDetectorTypesAndIgnoresTimeZone(): void
    {
        $data = $this->normalize(new Field(
            key: 'phone',
            value: '+33123456789',
            dataDetectorTypes: [DataDetectorTypeEnum::PHONE_NUMBER, DataDetectorTypeEnum::LINK, DataDetectorTypeEnum::ADDRESS, DataDetectorTypeEnum::CALENDAR_EVENT],
            ignoresTimeZone: true,
        ));

        self::assertSame(
            ['PKDataDetectorTypePhoneNumber', 'PKDataDetectorTypeLink', 'PKDataDetectorTypeAddress', 'PKDataDetectorTypeCalendarEvent'],
            $data['dataDetectorTypes'],
        );
        self::assertTrue($data['ignoresTimeZone']);

        // An empty list is meaningful (disables all detectors) and must be emitted.
        $empty = $this->normalize(new Field(key: 'k', value: 'v', dataDetectorTypes: []));
        self::assertSame([], $empty['dataDetectorTypes']);

        $none = $this->normalize(new Field(key: 'k', value: 'v'));
        self::assertSame(['key' => 'k', 'value' => 'v'], $none);
    }

    public function testSeatNewKeys(): void
    {
        $data = $this->normalize(new Seat(
            seatNumber: '12',
            seatAisle: '3',
            seatLevel: 'Upper',
            seatSectionColor: Color::fromRgb(23, 187, 82),
        ));

        self::assertSame([
            'seatNumber' => '12',
            'seatAisle' => '3',
            'seatLevel' => 'Upper',
            'seatSectionColor' => 'rgb(23, 187, 82)',
        ], $data);
    }

    public function testWifiNetworkCaptivePortalKeys(): void
    {
        $data = $this->normalize(new WifiNetwork(
            ssid: 'Venue',
            password: 'secret',
            captiveToken: 'tok',
            captiveTokenAuthURL: 'https://portal.example.com/auth',
        ));

        self::assertSame([
            'ssid' => 'Venue',
            'password' => 'secret',
            'captiveToken' => 'tok',
            'captiveTokenAuthURL' => 'https://portal.example.com/auth',
        ], $data);
    }

    public function testWifiNetworkAlwaysWritesPassword(): void
    {
        self::assertSame(
            ['ssid' => 'Venue', 'password' => 'secret'],
            $this->normalize(new WifiNetwork('Venue', 'secret')),
        );
    }

    public function testRelevantDateSingleDateAndInterval(): void
    {
        self::assertSame(['date' => '2026-12-20T20:00:00+01:00'], $this->normalize(new RelevantDate(date: '2026-12-20T20:00:00+01:00')));
        self::assertSame(
            ['startDate' => '2026-12-20T18:00:00+01:00', 'endDate' => '2026-12-20T23:00:00+01:00'],
            $this->normalize(new RelevantDate('2026-12-20T18:00:00+01:00', '2026-12-20T23:00:00+01:00')),
        );
    }

    public function testSemanticTagsNewKeys(): void
    {
        $strings = [
            'additionalTicketAttributes', 'admissionLevelAbbreviation', 'awayTeamLocation', 'entranceDescription', 'genre',
            'venueEntrance', 'venueEntranceDoor', 'venueEntranceGate', 'venueEntrancePortal', 'venuePhoneNumber',
            'venueOpenDate', 'venueCloseDate', 'venueDoorsOpenDate', 'venueGatesOpenDate', 'venueParkingLotsOpenDate',
            'venueFanZoneOpenDate', 'venueBoxOfficeOpenDate', 'confirmationNumber', 'flightCode',
            'departureLocationDescription', 'destinationLocationDescription', 'departurePlatform', 'departureStationName',
            'destinationPlatform', 'destinationStationName', 'carNumber', 'vehicleName', 'vehicleNumber', 'vehicleType',
            'securityScreening', 'transitStatus', 'transitStatusReason',
        ];

        $args = $this->valuesFor($strings);
        $data = $this->normalize(new SemanticTags(
            ...$args,
            albumIDs: ['album-1'],
            playlistIDs: ['pl-1', 'pl-2'],
            tailgatingAllowed: true,
            silenceRequested: false,
            duration: 7200,
        ));

        self::assertSame($args, array_intersect_key($data, $args));
        self::assertSame(['album-1'], $data['albumIDs']);
        self::assertSame(['pl-1', 'pl-2'], $data['playlistIDs']);
        self::assertTrue($data['tailgatingAllowed']);
        self::assertFalse($data['silenceRequested']);
        self::assertSame(7200, $data['duration']);

        self::assertEquals(new \ArrayObject(), $this->serializer->normalize(new SemanticTags()), 'an empty dictionary, {} in JSON');
    }
}
