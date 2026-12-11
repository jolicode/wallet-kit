<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Samsung\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalId\DigitalIdAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\SamsungRelatedCoupon;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo\PayAsYouGoAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class SamsungSharedValueObjectsNormalizerTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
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

    public function testSharedValueObjects(): void
    {
        self::assertSame(['data' => 'secret'], $this->normalize(new SamsungProvision('secret')));
        self::assertSame(['data' => 'secret', 'interval' => '60000'], $this->normalize(new SamsungProvision('secret', '60000')));

        self::assertSame(['data' => 'aGk='], $this->normalize(new SamsungFile('aGk=')));
        self::assertSame(['data' => 'aGk=', 'format' => 'png', 'status' => 'UNCHANGED'], $this->normalize(new SamsungFile('aGk=', 'png', 'UNCHANGED')));

        self::assertSame([], $this->normalize(new SamsungDateDetails()));
        self::assertSame(
            ['time' => 5, 'zoneId' => 'Europe/Paris', 'literalValue' => '2026-12-11T20:00:00', 'address' => '1 Main St', 'relativeNotiTime' => '30'],
            $this->normalize(new SamsungDateDetails('Europe/Paris', '2026-12-11T20:00:00', '1 Main St', '30', 5)),
        );

        self::assertSame(['title' => 'Drink'], $this->normalize(new SamsungRelatedCoupon('Drink')));
    }

    public function testProvisionDataIsHiddenFromDumps(): void
    {
        $provision = new SamsungProvision('top-secret', '1000');

        self::assertStringNotContainsString('top-secret', print_r($provision, true));
        self::assertStringNotContainsString('top-secret', var_export($provision->__debugInfo(), true));

        $parameter = new \ReflectionParameter([SamsungProvision::class, '__construct'], 'data');
        self::assertNotSame([], $parameter->getAttributes(\SensitiveParameter::class));
    }

    public function testProvisionOnEveryAccessCardType(): void
    {
        $provision = new SamsungProvision('p-data', '60000');
        $expected = ['provision.data' => 'p-data', 'provision.interval' => '60000'];

        foreach ([
            'idcard' => new DigitalIdAttributes('t', 'h', 'i', 1, 'p', '{}', provision: $provision),
            'digitalkey' => new DigitalKeyAttributes('t', 1, 'p', '{}', provision: $provision),
            'ticket' => new EventTicketAttributes('t', 'p', 1, 'R1', 2, 'n', 'l', 'n', 'd', provision: $provision),
            'loyalty' => new LoyaltyAttributes('t', 'p', 'l', 'n', 'd', provision: $provision),
            'payasyougo' => new PayAsYouGoAttributes('t', 'n', 'l', 'n', 'd', new SamsungBarcode(SerialTypeEnum::QRCODE, 'v'), provision: $provision),
        ] as $type => $attributes) {
            $data = $this->normalize($attributes);

            self::assertSame($expected, array_intersect_key($data, $expected), $type);
            // The pay-as-you-go model still emits an undocumented barcode (see SamsungModelConformanceTest).
            $data = array_filter($data, static fn (string $key): bool => !str_starts_with($key, 'barcode.'), \ARRAY_FILTER_USE_KEY);
            self::assertSamsungConforms($type, $data, false);
        }
    }

    public function testIdPhotoAsStringOrFile(): void
    {
        $asString = $this->normalize(new DigitalIdAttributes('t', 'h', 'i', 1, 'p', '{}', idPhoto: 'aGk='));
        self::assertSame('aGk=', $asString['idPhoto']);
        self::assertArrayNotHasKey('idPhoto.format', $asString);

        foreach ([
            'idcard' => new DigitalIdAttributes('t', 'h', 'i', 1, 'p', '{}', idPhoto: new SamsungFile('aGk=', 'jpeg', 'UNCHANGED')),
            'ticket' => new EventTicketAttributes('t', 'p', 1, 'R1', 2, 'n', 'l', 'n', 'd', idPhoto: new SamsungFile('aGk=', 'jpeg', 'UNCHANGED')),
            'loyalty' => new LoyaltyAttributes('t', 'p', 'l', 'n', 'd', idPhoto: new SamsungFile('aGk=', 'jpeg', 'UNCHANGED')),
        ] as $type => $attributes) {
            $data = $this->normalize($attributes);

            self::assertSame('aGk=', $data['idPhoto'], $type);
            self::assertSame('jpeg', $data['idPhoto.format'], $type);
            self::assertSame('UNCHANGED', $data['idPhoto.status'], $type);
            self::assertSamsungConforms($type, $data, false);
        }
    }

    public function testDocumentsAreNumbered(): void
    {
        $data = $this->normalize(new DigitalIdAttributes('t', 'h', 'i', 1, 'p', '{}', documents: [
            new SamsungFile('ZG9jMQ==', 'pdf'),
            new SamsungFile('ZG9jMg==', status: 'UNCHANGED'),
        ]));

        self::assertSame('ZG9jMQ==', $data['document1']);
        self::assertSame('pdf', $data['document1.format']);
        self::assertSame('ZG9jMg==', $data['document2']);
        self::assertSame('UNCHANGED', $data['document2.status']);
        self::assertArrayNotHasKey('document2.format', $data);
        self::assertSamsungConforms('idcard', $data);
    }

    public function testAtMostFiveDocuments(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('document{i}');

        $this->normalize(new DigitalIdAttributes('t', 'h', 'i', 1, 'p', '{}', documents: array_fill(0, 6, new SamsungFile('ZA=='))));
    }

    public function testRelatedCouponsAreNumbered(): void
    {
        $data = $this->normalize(new EventTicketAttributes('t', 'p', 1, 'R1', 2, 'n', 'l', 'n', 'd', relatedCoupons: [
            new SamsungRelatedCoupon('Free drink', providerName: 'Bar', value: 'DRINK-1', serialType: SerialTypeEnum::QRCODE, ptFormat: PtFormatEnum::QRCODE, ptSubFormat: PtSubFormatEnum::QR_CODE, notificationTime: 1765400000000),
            new SamsungRelatedCoupon('Parking', subtitle: 'Lot B'),
            new SamsungRelatedCoupon('Merch', errorCorrectionLevel: 'M'),
        ]));

        self::assertSame('Free drink', $data['relCoupon1.title']);
        self::assertSame('Bar', $data['relCoupon1.providerName']);
        self::assertSame('QRCODE', $data['relCoupon1.serialType']);
        self::assertSame('QR_CODE', $data['relCoupon1.ptSubFormat']);
        self::assertSame(1765400000000, $data['relCoupon1.notificationTime']);
        self::assertSame('Lot B', $data['relCoupon2.subtitle']);
        self::assertSame('M', $data['relCoupon3.errorCorrectionLevel']);
        self::assertSamsungConforms('ticket', $data, false);
    }

    public function testAtMostThreeRelatedCoupons(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('relCoupon{i}');

        $this->normalize(new EventTicketAttributes('t', 'p', 1, 'R1', 2, 'n', 'l', 'n', 'd', relatedCoupons: array_fill(0, 4, new SamsungRelatedCoupon('c'))));
    }

    public function testImage1AsStringOrImage(): void
    {
        $asString = $this->normalize(new GenericAttributes('t', 'p', 1, 'n', 'l', 'n', 'd', image1: 'https://example.com/i.png'));
        self::assertSame('https://example.com/i.png', $asString['image1']);
        self::assertArrayNotHasKey('image1.darkUrl', $asString);

        $data = $this->normalize(new GenericAttributes('t', 'p', 1, 'n', 'l', 'n', 'd',
            image1: new SamsungImage('https://example.com/dark.png', 'https://example.com/light.png', 'https://example.com/i.png'),
            image1Status: 'UNCHANGED',
        ));
        self::assertSame('https://example.com/i.png', $data['image1']);
        self::assertSame('https://example.com/dark.png', $data['image1.darkUrl']);
        self::assertSame('https://example.com/light.png', $data['image1.lightUrl']);
        self::assertSame('UNCHANGED', $data['image1.status']);
        self::assertSamsungConforms('generic', $data, false);
    }

    public function testGenericDateDetails(): void
    {
        $data = $this->normalize(new GenericAttributes('t', 'p', 1, 'n', 'l', 'n', 'd',
            startDateDetails: new SamsungDateDetails(zoneId: 'Europe/Paris', relativeNotiTime: '30'),
            endDateDetails: new SamsungDateDetails(literalValue: '2026-12-11T22:00:00', address: '1 Main St'),
        ));

        self::assertSame('Europe/Paris', $data['startDate.zoneId']);
        self::assertSame('30', $data['startDate.relativeNotiTime']);
        self::assertSame('2026-12-11T22:00:00', $data['endDate.literalValue']);
        self::assertSame('1 Main St', $data['endDate.address']);
        self::assertSamsungConforms('generic', $data, false);
    }
}
