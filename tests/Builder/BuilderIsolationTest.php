<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\Location;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each payload is detached from the builder and from the other payloads: no shared mutable model.
 */
final class BuilderIsolationTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(WalletPlatformContext): AbstractWalletBuilder}>
     */
    public static function verticals(): iterable
    {
        yield 'generic' => [static fn (WalletPlatformContext $c) => WalletPass::generic($c)];
        yield 'offer' => [static fn (WalletPlatformContext $c) => WalletPass::offer($c, '20% off', 'Shop', RedemptionChannelEnum::BOTH)];
        yield 'loyalty' => [static fn (WalletPlatformContext $c) => WalletPass::loyalty($c, 'Rewards')->withProgramLogo('https://example.com/logo.png')];
        yield 'eventTicket' => [static fn (WalletPlatformContext $c) => WalletPass::eventTicket($c, 'Concert')];
        yield 'flight' => [static fn (WalletPlatformContext $c) => WalletPass::flight($c, 'Pat Lee', new ReservationInfo(confirmationCode: 'ABC123'), new FlightHeader(flightNumber: '101'), new AirportInfo(airportIataCode: 'CDG'), new AirportInfo(airportIataCode: 'JFK'))->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-06-01 10:30'))];
        yield 'transit' => [static fn (WalletPlatformContext $c) => WalletPass::transit($c, TransitTypeEnum::RAIL, TripTypeEnum::ONE_WAY)->withLogo('https://example.com/logo.png')];
        yield 'giftCard' => [static fn (WalletPlatformContext $c) => WalletPass::giftCard($c, 'GC-1')];
    }

    /**
     * @param \Closure(WalletPlatformContext): AbstractWalletBuilder $factory
     */
    #[DataProvider('verticals')]
    public function testSuccessiveBuildsDoNotShareModels(\Closure $factory): void
    {
        $builder = $factory(self::context())
            ->addAppleBarcode(new Barcode('alt', BarcodeFormatEnum::QR, 'MSG-1', 'iso-8859-1'))
            ->addAppleLocation(new Location(48.85, 2.35))
            ->mutateApple(static function (Pass $pass): void {
                $pass->structure->backFields = [...$pass->structure->backFields ?? [], new Field('added', 'by mutator')];
            });

        $first = $builder->build();
        $second = $builder->build();

        self::assertCount(1, self::backFields($first->apple(), 'added'));
        self::assertCount(1, self::backFields($second->apple(), 'added'), 'the mutator does not add a field twice');

        $first->apple()->barcodes[0]->message = 'CHANGED';
        $first->apple()->locations[0]->latitude = 0.0;

        self::assertSame('MSG-1', $second->apple()->barcodes[0]->message);
        self::assertSame(48.85, $second->apple()->locations[0]->latitude);
        self::assertNotSame($first->google()->passObject, $second->google()->passObject);
    }

    /**
     * @param \Closure(WalletPlatformContext): AbstractWalletBuilder $factory
     */
    #[DataProvider('verticals')]
    public function testMutateAppleDoesNotChangeGoogle(\Closure $factory): void
    {
        $built = $factory(self::context())
            ->addAppleBarcode(new Barcode('alt', BarcodeFormatEnum::QR, 'MSG-1', 'iso-8859-1'))
            ->mutateApple(static function (Pass $pass): void {
                $pass->barcodes[0]->message = 'APPLE-ONLY';
            })
            ->build();

        self::assertSame('APPLE-ONLY', $built->apple()->barcodes[0]->message);
        self::assertSame('MSG-1', $built->google()->passObject->barcode?->value);
    }

    /**
     * @param \Closure(WalletPlatformContext): AbstractWalletBuilder $factory
     */
    #[DataProvider('verticals')]
    public function testBuilderChangesAfterBuildDoNotReachThePayloads(\Closure $factory): void
    {
        $barcode = new Barcode('alt', BarcodeFormatEnum::QR, 'MSG-1', 'iso-8859-1');
        $builder = $factory(self::context())->addAppleBarcode($barcode);

        $built = $builder->build();

        $barcode->message = 'CHANGED';
        $builder->addAppleBarcode(new Barcode('alt', BarcodeFormatEnum::QR, 'MSG-2', 'iso-8859-1'));

        self::assertCount(1, $built->apple()->barcodes);
        self::assertSame('MSG-1', $built->apple()->barcodes[0]->message);
        self::assertSame('MSG-1', $built->google()->passObject->barcode?->value);
    }

    public function testBuilderChangesAfterBuildDoNotReachSamsung(): void
    {
        $barcode = new Barcode('alt', BarcodeFormatEnum::QR, 'MSG-1', 'iso-8859-1');
        $builder = WalletPass::generic(self::context())
            ->withSamsungMainImage('https://example.com/main.png')
            ->addAppleBarcode($barcode);

        $built = $builder->build();
        $barcode->message = 'CHANGED';
        $builder->withSamsungMainImage('https://example.com/other.png');

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(GenericAttributes::class, $attributes);
        self::assertSame('MSG-1', $attributes->serial1?->value);
        self::assertSame('https://example.com/main.png', $attributes->mainImg);
    }

    /**
     * @return list<Field>
     */
    private static function backFields(Pass $pass, string $key): array
    {
        return array_values(array_filter($pass->structure->backFields ?? [], static fn (Field $f): bool => $key === $f->key));
    }

    private static function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())
            ->withApple(teamIdentifier: 'TEAM1', passTypeIdentifier: 'pass.com.example', serialNumber: 'SN-1', organizationName: 'Org', description: 'Example pass')
            ->withGoogle(classId: '3388000000012345.class', objectId: '3388000000012345.object')
            ->withSamsung(refId: 'ref-1', appLinkLogo: 'https://example.com/app.png', appLinkName: 'App', appLinkData: 'https://example.com/app');
    }
}
