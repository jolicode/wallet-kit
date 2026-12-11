<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\Samsung\AbstractSamsungOnlyWalletBuilder;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\ApplePassNotAvailableException;
use Jolicode\WalletKit\Exception\GoogleWalletPairNotAvailableException;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Exception\MissingRequiredFieldException;
use Jolicode\WalletKit\Exception\SamsungPlatformContextRequiredException;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * Samsung-only builders (idcard, payasyougo, digitalkey, reservation, transitcard,
 * clip), checked against the Card Specifications (required keys included).
 */
final class SamsungOnlyBuilderPayloadTest extends TestCase
{
    use PayloadAssertTrait;

    private const string LOGO = 'https://example.com/logo.png';

    private const string MAIN_IMG = 'https://example.com/main.png';

    private const int ISSUED = 1765400000000;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private static function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())->withSamsung(
            refId: 'ref-1',
            appLinkLogo: self::LOGO,
            appLinkName: 'Example App',
            appLinkData: 'https://example.com/app',
            providerName: 'Example Provider',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Card $card, string $cardType): array
    {
        $json = $this->serializer->normalize($card);
        self::assertIsArray($json);
        self::assertSame($cardType, $json['card']['type']);
        $attributes = $json['card']['data'][0]['attributes'];

        $checked = $attributes;
        if ('payasyougo' === $cardType) {
            // The pay-as-you-go model requires a barcode the current spec no longer documents
            // (see SamsungModelConformanceTest::KNOWN_UNDOCUMENTED).
            $checked = array_filter($checked, static fn (string $key): bool => !str_starts_with($key, 'barcode.'), \ARRAY_FILTER_USE_KEY);
        }
        self::assertSamsungConforms($cardType, $checked);

        return $attributes;
    }

    /**
     * Minimal builders, keyed by Samsung card type.
     *
     * @return array<string, \Closure(WalletPlatformContext): AbstractSamsungOnlyWalletBuilder>
     */
    private static function factories(): array
    {
        return [
            'idcard' => static fn (WalletPlatformContext $c) => WalletPass::samsungIdCard($c, 'Employee ID', 'Pat Lee', 'EMP-1', self::ISSUED, '{"call":"+33100000000"}'),
            'payasyougo' => static fn (WalletPlatformContext $c) => WalletPass::samsungPayAsYouGo($c, 'EV Charge', new SamsungBarcode(SerialTypeEnum::QRCODE, 'EV-1', PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE))->withSamsungNotice('Plug in and scan.'),
            'digitalkey' => static fn (WalletPlatformContext $c) => WalletPass::samsungDigitalKey($c, 'Home key', new \DateTimeImmutable('@1765400000'), '{"call":"+33100000000"}'),
            'reservation' => static fn (WalletPlatformContext $c) => WalletPass::samsungReservation($c, 'Dinner', 'R-42', 'Pat Lee', 'Pat', 'Lee', '+33100000000', self::MAIN_IMG),
            'transitcard' => static fn (WalletPlatformContext $c) => WalletPass::samsungTransitCard($c, 'City Pass'),
            'clip' => static fn (WalletPlatformContext $c) => WalletPass::samsungClip($c, 'Paris trip', self::MAIN_IMG, self::ISSUED, 'Europe/Paris')->withSamsungNotice('Have a nice trip.'),
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cardTypes(): iterable
    {
        foreach (array_keys(self::factories()) as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('cardTypes')]
    public function testMinimalBuilderConformsAndIsSamsungOnly(string $cardType): void
    {
        $built = self::factories()[$cardType](self::context())->build();

        $attributes = $this->attributes($built->samsung(), $cardType);
        self::assertSame('others', $built->samsung()->subType->value);
        self::assertNotEmpty($attributes);

        $this->assertThrows(ApplePassNotAvailableException::class, static fn () => $built->apple());
        $this->assertThrows(GoogleWalletPairNotAvailableException::class, static fn () => $built->google());
    }

    #[DataProvider('cardTypes')]
    public function testBuilderRequiresASamsungContext(string $cardType): void
    {
        $this->expectException(SamsungPlatformContextRequiredException::class);

        self::factories()[$cardType]((new WalletPlatformContext())->withGoogle('3388.class', '3388.object'));
    }

    #[DataProvider('cardTypes')]
    public function testMutateSamsungIsApplied(string $cardType): void
    {
        $built = self::factories()[$cardType](self::context())
            ->mutateSamsung(static function (Card $card): void {
                $card->data[0]->refId = 'mutated';
            })
            ->build();

        self::assertSame('mutated', $built->samsung()->data[0]->refId);
    }

    #[DataProvider('cardTypes')]
    public function testForbiddenSubTypeIsRejected(string $cardType): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('"airlines"');

        self::factories()[$cardType](self::context())->withSubType(CardSubTypeEnum::AIRLINES);
    }

    public function testSubTypeChangedByMutateSamsungIsChecked(): void
    {
        $this->expectException(InvalidPayloadException::class);

        WalletPass::samsungTransitCard(self::context(), 'City Pass')
            ->mutateSamsung(static function (Card $card): void {
                $card->subType = CardSubTypeEnum::HOTELS;
            })
            ->build();
    }

    public function testIdCard(): void
    {
        $built = WalletPass::samsungIdCard(self::context(), 'Employee ID', 'Pat Lee', 'EMP-1', self::ISSUED, '{}')
            ->withSubType(CardSubTypeEnum::EMPLOYEES)
            ->withIdPhoto(new SamsungFile('cGhvdG8=', 'jpeg'))
            ->withDocument(new SamsungFile('ZG9j', 'pdf'))
            ->withDocument(new SamsungFile('ZG9jMg==', 'png', 'UNCHANGED'))
            ->withProvision(new SamsungProvision('secret', '60000'))
            ->withExpiry(new \DateTimeImmutable('2027-01-01T00:00:00+00:00'))
            ->withSamsungLogo(self::LOGO)
            ->withBackgroundColor(Color::fromHex('#112233'))
            ->withForegroundColor(Color::fromHex('#ffffff'))
            ->build();

        $attributes = $this->attributes($built->samsung(), 'idcard');
        self::assertSame('employees', $built->samsung()->subType->value);
        self::assertSame('Example Provider', $attributes['providerName']);
        self::assertSame(self::ISSUED, $attributes['issueDate']);
        self::assertSame(1798761600000, $attributes['expiry']);
        self::assertSame('cGhvdG8=', $attributes['idPhoto']);
        self::assertSame('jpeg', $attributes['idPhoto.format']);
        self::assertSame('ZG9jMg==', $attributes['document2']);
        self::assertSame('UNCHANGED', $attributes['document2.status']);
        self::assertSame('secret', $attributes['provision.data']);
        self::assertSame(self::LOGO, $attributes['logoImage']);
        self::assertSame('#112233', $attributes['bgColor']);
        self::assertSame('light', $attributes['fontColor']);
    }

    public function testIdCardRequiresAProviderName(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('providerName');

        WalletPass::samsungIdCard((new WalletPlatformContext())->withSamsung(refId: 'ref-1'), 'ID', 'Pat', 'EMP-1', self::ISSUED, '{}')->build();
    }

    public function testPayAsYouGo(): void
    {
        $built = WalletPass::samsungPayAsYouGo(self::context(), 'EV Charge', new SamsungBarcode(SerialTypeEnum::QRCODE, 'EV-1', PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE))
            ->withSubType(CardSubTypeEnum::EV_CHARGES)
            ->withSamsungNotice('Plug in and scan.')
            ->withProvision(new SamsungProvision('p'))
            ->withIdentifier('EV-USER-1')
            ->withGrade('Gold')
            ->build();

        $attributes = $this->attributes($built->samsung(), 'payasyougo');
        self::assertSame('EV-USER-1', $attributes['identifier']);
        self::assertSame('Gold', $attributes['grade']);
        self::assertSame('p', $attributes['provision.data']);
    }

    public function testPayAsYouGoRequiresANotice(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('noticeDesc');

        WalletPass::samsungPayAsYouGo(self::context(), 'EV', new SamsungBarcode(SerialTypeEnum::QRCODE, 'v'))->build();
    }

    public function testDigitalKey(): void
    {
        $built = WalletPass::samsungDigitalKey(self::context(), 'Home key', self::ISSUED, '{}')
            ->withSubType(CardSubTypeEnum::DOORS)
            ->withKeyId('KEY-1')
            ->withKeyStatus('LOCKED')
            ->withHolderName('Pat Lee')
            ->withProvision(new SamsungProvision('p', '1000'))
            ->withSamsungBarcode(new SamsungBarcode(SerialTypeEnum::QRCODE, 'K', PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE, interval: '30000'))
            ->build();

        $attributes = $this->attributes($built->samsung(), 'digitalkey');
        self::assertSame('KEY-1', $attributes['keyId']);
        self::assertSame('LOCKED', $attributes['keyStatus']);
        self::assertSame('Pat Lee', $attributes['holderName']);
        self::assertSame('1000', $attributes['provision.interval']);
        self::assertSame('30000', $attributes['barcode.interval']);
        self::assertSame(self::LOGO, $attributes['appLinkLogo']);
    }

    public function testReservation(): void
    {
        $built = WalletPass::samsungReservation(self::context(), 'Car rental', 'R-42', 'Pat Lee', 'Pat', 'Lee', '+33100000000', self::MAIN_IMG)
            ->withSubType(CardSubTypeEnum::RENTAL_CARS)
            ->withStartDateDetails(self::ISSUED, new SamsungDateDetails(zoneId: 'Europe/Paris', address: '1 Main St'))
            ->withEndDateDetails(self::ISSUED + 86400000, new SamsungDateDetails(literalValue: '2026-12-12T10:00:00'))
            ->withArrival(new SamsungDateDetails(zoneId: 'Europe/Paris', time: self::ISSUED + 3600000))
            ->build();

        $attributes = $this->attributes($built->samsung(), 'reservation');
        self::assertSame('rentalcars', $built->samsung()->subType->value);
        self::assertSame('Example Provider', $attributes['providerName']);
        self::assertSame(self::ISSUED, $attributes['startDate']);
        self::assertSame('Europe/Paris', $attributes['startDate.zoneId']);
        self::assertSame('1 Main St', $attributes['startDate.address']);
        self::assertSame('2026-12-12T10:00:00', $attributes['endDate.literalValue']);
        self::assertSame(self::ISSUED + 3600000, $attributes['arrival.time']);
    }

    public function testReservationProviderNameIsRequiredForRentalCars(): void
    {
        $context = (new WalletPlatformContext())->withSamsung(refId: 'ref-1', appLinkLogo: self::LOGO, appLinkName: 'App', appLinkData: 'https://example.com/app');

        // Optional for restaurants…
        WalletPass::samsungReservation($context, 'Dinner', 'R-42', 'Pat Lee', 'Pat', 'Lee', '+33', self::MAIN_IMG)->withSubType(CardSubTypeEnum::RESTAURANTS)->build();

        // …required for rental cars.
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('providerName');

        WalletPass::samsungReservation($context, 'Car', 'R-42', 'Pat Lee', 'Pat', 'Lee', '+33', self::MAIN_IMG)->withSubType(CardSubTypeEnum::RENTAL_CARS)->build();
    }

    public function testTransitCardWithTotpBarcode(): void
    {
        $built = WalletPass::samsungTransitCard(self::context(), 'City Pass')
            ->withTrips(10, 7)
            ->withBalance('$ 12.50')
            ->withTotpBarcode('JBSWY3DPEHPK3PXP', 'BASE32', 'TOTP_SHA1', 6, 30000)
            ->build();

        $attributes = $this->attributes($built->samsung(), 'transitcard');
        self::assertSame('10', $attributes['totalTrips']);
        self::assertSame('7', $attributes['remainingTrips']);
        self::assertSame('$ 12.50', $attributes['balance']);
        self::assertSame('TOTP', $attributes['barcode.generationType']);
        self::assertSame('JBSWY3DPEHPK3PXP', $attributes['barcode.secretKey']);
        self::assertSame('BASE32', $attributes['barcode.secretKeyEncoding']);
        self::assertSame(6, $attributes['barcode.totpDigits']);
        self::assertSame(30000, $attributes['barcode.totpPeriodMillis']);
    }

    public function testTransitCardRequiresAppLinks(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('appLinkLogo');

        WalletPass::samsungTransitCard((new WalletPlatformContext())->withSamsung(refId: 'ref-1', providerName: 'P'), 'City Pass')->build();
    }

    public function testClip(): void
    {
        $start = new \DateTimeImmutable('2026-12-20T08:00:00+01:00');
        $built = WalletPass::samsungClip(self::context(), 'Paris trip', self::MAIN_IMG, $start, 'Europe/Paris')
            ->withSubType(CardSubTypeEnum::TRIPS)
            ->withSamsungNotice('Have a nice trip.')
            ->withEndDate(new \DateTimeImmutable('2026-12-27T18:00:00+01:00'), 'Europe/Paris')
            ->withDestination('France', 'Paris')
            ->build();

        $attributes = $this->attributes($built->samsung(), 'clip');
        self::assertSame($start->getTimestamp() * 1000, $attributes['startDate']);
        self::assertSame('Europe/Paris', $attributes['startDate.zoneId']);
        self::assertSame('Europe/Paris', $attributes['endDate.zoneId']);
        self::assertSame('France', $attributes['country']);
        self::assertSame('Paris', $attributes['city']);
    }

    public function testClipRequiresANotice(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('noticeDesc');

        WalletPass::samsungClip(self::context(), 'Trip', self::MAIN_IMG, self::ISSUED, 'Europe/Paris')->build();
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    private function assertThrows(string $exception, \Closure $call): void
    {
        try {
            $call();
        } catch (\Throwable $e) {
            self::assertInstanceOf($exception, $e);

            return;
        }

        self::fail(\sprintf('Expected %s.', $exception));
    }
}
