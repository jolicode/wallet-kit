<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\Flight\FlightWalletBuilder;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Generic\ExpiryNotification;
use Jolicode\WalletKit\Pass\Android\Model\Generic\Notifications;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPoints;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPointsBalance;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LinksModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SaveRestrictions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimationTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ViewUnlockRequirementEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * Google-only builder setters: common ones on every vertical, then the per-vertical ones.
 */
final class GoogleSpecificSettersTest extends TestCase
{
    use PayloadAssertTrait;

    private const string LOGO = 'https://example.com/logo.png';
    private const string WIDE_LOGO = 'https://example.com/wide-logo.png';
    private const string HERO = 'https://example.com/hero.png';

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private static function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())->withGoogle(
            classId: '3388000000012345.class',
            objectId: '3388000000012345.object',
            issuerName: 'Issuer Inc.',
        );
    }

    private static function flightHeader(): FlightHeader
    {
        return new FlightHeader(carrier: new FlightCarrier(carrierIataCode: 'ZZ'), flightNumber: '101');
    }

    private static function flight(FlightHeader $header): FlightWalletBuilder
    {
        return WalletPass::flight(
            self::context(),
            'Pat Lee',
            new ReservationInfo(confirmationCode: 'ABC'),
            $header,
            new AirportInfo(airportIataCode: 'SFO'),
            new AirportInfo(airportIataCode: 'LAX'),
        )->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-12-24T10:00:00'));
    }

    /**
     * Each builder with only what its vertical requires; logos come from withGoogleLogo().
     *
     * @return iterable<string, array{\Closure(): AbstractWalletBuilder, string, string, string}>
     */
    public static function verticals(): iterable
    {
        yield 'Generic' => [static fn () => WalletPass::generic(self::context()), 'Generic', 'object', 'logo'];
        yield 'Offer' => [static fn () => WalletPass::offer(self::context(), 'Deal', 'Shop', RedemptionChannelEnum::INSTORE), 'Offer', 'class', 'titleImage'];
        yield 'Loyalty' => [static fn () => WalletPass::loyalty(self::context(), 'Rewards'), 'Loyalty', 'class', 'programLogo'];
        yield 'GiftCard' => [static fn () => WalletPass::giftCard(self::context(), '4111'), 'GiftCard', 'class', 'programLogo'];
        yield 'EventTicket' => [static fn () => WalletPass::eventTicket(self::context(), 'Concert'), 'EventTicket', 'class', 'logo'];
        yield 'Transit' => [static fn () => WalletPass::transit(self::context(), TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY), 'Transit', 'class', 'logo'];
        yield 'Flight' => [static fn () => self::flight(self::flightHeader()), 'Flight', 'class', 'flightHeader.carrier.airlineLogo'];
    }

    /**
     * @param \Closure(): AbstractWalletBuilder $builder
     */
    #[DataProvider('verticals')]
    public function testObjectLinksStayOffTheSharedClass(\Closure $builder, string $vertical, string $logoOn, string $logoPath): void
    {
        $pair = $builder()
            ->withGoogleLogo(self::LOGO)
            ->withGoogleLinksModuleData(new LinksModuleData([new Uri('https://example.com/holder/42', 'My booking')]))
            ->build()
            ->google();

        [$class, $object] = $this->normalizeAndAssertConforms($pair, $vertical);

        self::assertSame('https://example.com/holder/42', $object['linksModuleData']['uris'][0]['uri']);
        self::assertArrayNotHasKey('linksModuleData', $class, 'per-holder links must not reach the class every holder shares');

        $pair = $builder()
            ->withGoogleLogo(self::LOGO)
            ->withGoogleClassLinksModuleData(new LinksModuleData([new Uri('https://example.com/faq', 'FAQ')]))
            ->build()
            ->google();

        [$class, $object] = $this->normalizeAndAssertConforms($pair, $vertical);

        self::assertSame('https://example.com/faq', $class['linksModuleData']['uris'][0]['uri']);
        self::assertArrayNotHasKey('linksModuleData', $object);
    }

    /**
     * @param \Closure(): AbstractWalletBuilder $builder
     */
    #[DataProvider('verticals')]
    public function testCommonGoogleSettersLandOnClassAndObject(\Closure $builder, string $vertical, string $logoOn, string $logoPath): void
    {
        $pair = $builder()
            ->withGoogleCallbackOptions(new CallbackOptions(url: 'https://example.com/callback'))
            ->withGoogleSecurityAnimation(new SecurityAnimation(SecurityAnimationTypeEnum::FOIL_SHIMMER))
            ->withGoogleViewUnlockRequirement(ViewUnlockRequirementEnum::UNLOCK_REQUIRED_TO_VIEW)
            ->withGoogleRotatingBarcode(new RotatingBarcode(type: BarcodeTypeEnum::QR_CODE, valuePattern: 'code-{totp_value_0}'))
            ->withGoogleSaveRestrictions(new SaveRestrictions(hash('sha256', 'example@example.com')))
            ->withGoogleHeroImage(self::HERO)
            ->withGoogleLogo(self::LOGO, self::WIDE_LOGO)
            ->build()
            ->google();

        [$class, $object] = $this->normalizeAndAssertConforms($pair, $vertical);

        self::assertSame(['url' => 'https://example.com/callback'], $class['callbackOptions']);
        self::assertSame(['animationType' => 'FOIL_SHIMMER'], $class['securityAnimation']);
        self::assertSame('UNLOCK_REQUIRED_TO_VIEW', $class['viewUnlockRequirement']);
        self::assertSame(['type' => 'QR_CODE', 'valuePattern' => 'code-{totp_value_0}'], $object['rotatingBarcode']);
        self::assertSame(['restrictToEmailSha256' => hash('sha256', 'example@example.com')], $object['saveRestrictions']);
        self::assertSame(self::HERO, $object['heroImage']['sourceUri']['uri']);

        if ('Generic' === $vertical) {
            self::assertArrayNotHasKey('heroImage', $class, 'GenericClass has no heroImage');
        } else {
            self::assertSame(self::HERO, $class['heroImage']['sourceUri']['uri']);
        }

        $payload = 'class' === $logoOn ? $class : $object;
        $wideKey = match ($logoPath) {
            'logo' => 'wideLogo',
            'titleImage' => 'wideTitleImage',
            'programLogo' => 'wideProgramLogo',
            default => 'flightHeader.carrier.wideAirlineLogo',
        };
        self::assertSame(self::LOGO, self::path($payload, $logoPath)['sourceUri']['uri']);
        self::assertSame(self::WIDE_LOGO, self::path($payload, $wideKey)['sourceUri']['uri']);
    }

    /**
     * @param \Closure(): AbstractWalletBuilder $builder
     */
    #[DataProvider('verticals')]
    public function testCommonGoogleSettersAreOmittedByDefault(\Closure $builder, string $vertical, string $logoOn, string $logoPath): void
    {
        $b = $builder();
        if ('Loyalty' === $vertical || 'Transit' === $vertical) {
            $b->withGoogleLogo(self::LOGO);
        }

        [$class, $object] = $this->normalizeAndAssertConforms($b->build()->google(), $vertical);

        foreach (['callbackOptions', 'securityAnimation', 'viewUnlockRequirement', 'heroImage'] as $key) {
            self::assertArrayNotHasKey($key, $class);
        }
        foreach (['rotatingBarcode', 'saveRestrictions', 'heroImage'] as $key) {
            self::assertArrayNotHasKey($key, $object);
        }
    }

    public function testMutateGoogleStillRunsLastAndWins(): void
    {
        $pair = WalletPass::offer(self::context(), 'Deal', 'Shop', RedemptionChannelEnum::INSTORE)
            ->withGoogleViewUnlockRequirement(ViewUnlockRequirementEnum::UNLOCK_REQUIRED_TO_VIEW)
            ->withGoogleHeroImage(self::HERO)
            ->mutateGoogle(static function (GoogleWalletPair $pair): void {
                self::assertSame(ViewUnlockRequirementEnum::UNLOCK_REQUIRED_TO_VIEW, $pair->issuerClass->viewUnlockRequirement);
                $pair->issuerClass->viewUnlockRequirement = ViewUnlockRequirementEnum::UNLOCK_NOT_REQUIRED;
                $pair->passObject->heroImage = null;
            })
            ->build()
            ->google();

        self::assertSame(ViewUnlockRequirementEnum::UNLOCK_NOT_REQUIRED, $pair->issuerClass->viewUnlockRequirement);
        self::assertNull($pair->passObject->heroImage);
    }

    public function testTransitWithLogoStaysAnAliasOfGoogleLogo(): void
    {
        $pair = WalletPass::transit(self::context(), TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY)
            ->withGoogleLogo('https://example.com/old.png', self::WIDE_LOGO)
            ->withLogo(self::LOGO)
            ->build()
            ->google();

        [$class] = $this->normalizeAndAssertConforms($pair, 'Transit');
        self::assertSame(self::LOGO, $class['logo']['sourceUri']['uri']);
        self::assertSame(self::WIDE_LOGO, $class['wideLogo']['sourceUri']['uri'], 'withLogo() keeps the wide logo');
    }

    public function testLoyaltyWithProgramLogoStaysAnAliasOfGoogleLogo(): void
    {
        $pair = WalletPass::loyalty(self::context(), 'Rewards')
            ->withProgramLogo(self::LOGO)
            ->build()
            ->google();

        [$class] = $this->normalizeAndAssertConforms($pair, 'Loyalty');
        self::assertSame(self::LOGO, $class['programLogo']['sourceUri']['uri']);
        self::assertArrayNotHasKey('wideProgramLogo', $class);
    }

    public function testFlightLogoDoesNotModifyTheCallersHeader(): void
    {
        $header = self::flightHeader();
        $carrier = $header->carrier;

        $pair = self::flight($header)->withGoogleLogo(self::LOGO)->build()->google();

        self::assertSame($carrier, $header->carrier);
        self::assertNull($carrier?->airlineLogo);
        self::assertNotSame($header, $pair->issuerClass->flightHeader ?? null);

        [$class] = $this->normalizeAndAssertConforms($pair, 'Flight');
        self::assertSame('ZZ', $class['flightHeader']['carrier']['carrierIataCode']);
        self::assertSame(self::LOGO, $class['flightHeader']['carrier']['airlineLogo']['sourceUri']['uri']);
    }

    public function testFlightWithoutLogoKeepsTheCallersHeader(): void
    {
        $header = self::flightHeader();

        $pair = self::flight($header)->build()->google();

        // An equal copy: the payload never shares a model with the caller or the builder.
        self::assertEquals($header, $pair->issuerClass->flightHeader ?? null);
        self::assertNotSame($header, $pair->issuerClass->flightHeader ?? null);
    }

    public function testFlightLogoCreatesAMissingCarrier(): void
    {
        $pair = self::flight(new FlightHeader(flightNumber: '101'))->withGoogleLogo(null, self::WIDE_LOGO)->build()->google();

        [$class] = $this->normalizeAndAssertConforms($pair, 'Flight');
        self::assertSame(['wideAirlineLogo' => ['sourceUri' => ['uri' => self::WIDE_LOGO]]], $class['flightHeader']['carrier']);
    }

    public function testLoyaltyPoints(): void
    {
        $pair = WalletPass::loyalty(self::context(), 'Rewards')
            ->withProgramLogo(self::LOGO)
            ->withPoints('Points', 120)
            ->withSecondaryLoyaltyPoints(new LoyaltyPoints(label: 'Credit', balance: new LoyaltyPointsBalance(money: new Money('5000000', 'EUR'))))
            ->build()
            ->google();

        [, $object] = $this->normalizeAndAssertConforms($pair, 'Loyalty');
        self::assertSame(['label' => 'Points', 'balance' => ['int' => 120]], $object['loyaltyPoints']);
        self::assertSame(['label' => 'Credit', 'balance' => ['money' => ['micros' => '5000000', 'currencyCode' => 'EUR']]], $object['secondaryLoyaltyPoints']);
    }

    /**
     * @return iterable<string, array{int|float|string|Money, array<string, mixed>}>
     */
    public static function pointBalances(): iterable
    {
        yield 'int' => [42, ['int' => 42]];
        yield 'float' => [4.5, ['double' => 4.5]];
        yield 'string' => ['Gold', ['string' => 'Gold']];
        yield 'money' => [new Money('1000000', 'USD'), ['money' => ['micros' => '1000000', 'currencyCode' => 'USD']]];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('pointBalances')]
    public function testWithPointsMapsEveryBalanceType(int|float|string|Money $balance, array $expected): void
    {
        $pair = WalletPass::loyalty(self::context(), 'Rewards')
            ->withProgramLogo(self::LOGO)
            ->withPoints('Balance', $balance)
            ->build()
            ->google();

        [, $object] = $this->normalizeAndAssertConforms($pair, 'Loyalty');
        self::assertSame($expected, $object['loyaltyPoints']['balance']);
    }

    public function testGiftCardBalance(): void
    {
        $pair = WalletPass::giftCard(self::context(), '4111')
            ->withBalanceMicros(25_500_000, 'EUR', new \DateTimeImmutable('2026-12-01T10:00:00+01:00'))
            ->build()
            ->google();

        [, $object] = $this->normalizeAndAssertConforms($pair, 'GiftCard');
        self::assertSame(['micros' => '25500000', 'currencyCode' => 'EUR'], $object['balance']);
        self::assertSame(['date' => '2026-12-01T10:00:00+01:00'], $object['balanceUpdateTime']);
    }

    public function testGiftCardBalanceWithoutUpdateTime(): void
    {
        $pair = WalletPass::giftCard(self::context(), '4111')
            ->withBalance(new Money('1000000', 'USD'))
            ->build()
            ->google();

        [, $object] = $this->normalizeAndAssertConforms($pair, 'GiftCard');
        self::assertSame(['micros' => '1000000', 'currencyCode' => 'USD'], $object['balance']);
        self::assertArrayNotHasKey('balanceUpdateTime', $object);
    }

    public function testEventTicketSeatAndTicketType(): void
    {
        $pair = WalletPass::eventTicket(self::context(), 'Concert')
            ->withSeat('12', 'F', 'Orchestra', 'B')
            ->withTicketType('VIP')
            ->build()
            ->google();

        [, $object] = $this->normalizeAndAssertConforms($pair, 'EventTicket');
        self::assertSame('12', $object['seatInfo']['seat']['defaultValue']['value']);
        self::assertSame('F', $object['seatInfo']['row']['defaultValue']['value']);
        self::assertSame('Orchestra', $object['seatInfo']['section']['defaultValue']['value']);
        self::assertSame('B', $object['seatInfo']['gate']['defaultValue']['value']);
        self::assertSame('VIP', $object['ticketType']['defaultValue']['value']);
    }

    public function testEventTicketPartialSeatAndReset(): void
    {
        $builder = WalletPass::eventTicket(self::context(), 'Concert')->withSeat(null, null, 'Pit');

        [, $object] = $this->normalizeAndAssertConforms($builder->build()->google(), 'EventTicket');
        self::assertSame(['section'], array_keys($object['seatInfo']));

        [, $object] = $this->normalizeAndAssertConforms($builder->withSeat(null)->build()->google(), 'EventTicket');
        self::assertArrayNotHasKey('seatInfo', $object);
    }

    public function testOfferDetailsAndFinePrint(): void
    {
        $pair = WalletPass::offer(self::context(), 'Deal', 'Shop', RedemptionChannelEnum::INSTORE)
            ->withDetails('20% off every shoe')
            ->withFinePrint('One per customer')
            ->build()
            ->google();

        [$class] = $this->normalizeAndAssertConforms($pair, 'Offer');
        self::assertSame('20% off every shoe', $class['details']);
        self::assertSame('One per customer', $class['finePrint']);
    }

    public function testGenericNotifications(): void
    {
        $pair = WalletPass::generic(self::context())
            ->withGoogleNotifications(new Notifications(expiryNotification: new ExpiryNotification(true)))
            ->build()
            ->google();

        [, $object] = $this->normalizeAndAssertConforms($pair, 'Generic');
        self::assertSame(['expiryNotification' => ['enableNotification' => true]], $object['notifications']);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function normalizeAndAssertConforms(GoogleWalletPair $pair, string $vertical): array
    {
        $class = $this->serializer->normalize($pair->issuerClass);
        $object = $this->serializer->normalize($pair->passObject);
        self::assertIsArray($class);
        self::assertIsArray($object);
        self::assertGoogleConformsTo($vertical . 'Class', $class);
        self::assertGoogleConformsTo($vertical . 'Object', $object);

        return [$class, $object];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function path(array $data, string $path): array
    {
        foreach (explode('.', $path) as $key) {
            self::assertIsArray($data);
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }
        self::assertIsArray($data);

        return $data;
    }
}
