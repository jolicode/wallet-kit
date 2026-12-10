<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Apple;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Tests\Builder\ModelPopulator;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;

/**
 * Every key the Apple models can emit must exist in Apple's Wallet Passes reference.
 */
final class AppleModelConformanceTest extends TestCase
{
    use PayloadAssertTrait;

    public function testFullyPopulatedPassConformsToAppleReference(): void
    {
        $pass = (new ModelPopulator([
            RelevantDate::class => static fn (): RelevantDate => RelevantDate::between('2026-01-01T10:00:00Z', '2026-01-01T12:00:00Z'),
        ]))->populate(Pass::class);
        $data = WalletSerializerFactory::create()->normalize($pass);

        self::assertIsArray($data);
        self::assertAppleConforms($data);
    }

    public function testMinimalPassOmitsNullAltTextAndEmptyUserInfo(): void
    {
        $pass = new Pass(
            description: 'd',
            organizationName: 'o',
            teamIdentifier: 't',
            passTypeIdentifier: 'p',
            formatVersion: 1,
            serialNumber: 's',
            passType: PassTypeEnum::GENERIC,
            structure: new PassStructure(),
            barcodes: [new Barcode(null, BarcodeFormatEnum::QR, 'm', 'iso-8859-1')],
            userInfo: [],
        );

        $serializer = WalletSerializerFactory::create();
        $data = $serializer->normalize($pass);
        self::assertIsArray($data);
        self::assertAppleConforms($data);
        self::assertArrayNotHasKey('altText', $data['barcodes'][0]);

        $json = $serializer->serialize($pass, 'json');
        self::assertStringNotContainsString('"userInfo":[]', $json);
    }

    public function testRelevantDateSingleDateForm(): void
    {
        $data = WalletSerializerFactory::create()->normalize(RelevantDate::at('2026-01-01T10:00:00Z'));

        self::assertSame(['date' => '2026-01-01T10:00:00Z'], $data);
    }

    public function testRelevantDateRejectsMixedForms(): void
    {
        $this->expectException(InvalidPayloadException::class);

        new RelevantDate(startDate: '2026-01-01T10:00:00Z', endDate: '2026-01-01T12:00:00Z', date: '2026-01-01T10:00:00Z');
    }

    public function testRelevantDateRejectsOpenInterval(): void
    {
        $this->expectException(InvalidPayloadException::class);

        new RelevantDate(startDate: '2026-01-01T10:00:00Z');
    }

    public function testServiceUrlsAreTopLevelKeys(): void
    {
        $pass = new Pass(
            description: 'd',
            organizationName: 'o',
            teamIdentifier: 't',
            passTypeIdentifier: 'p',
            formatVersion: 1,
            serialNumber: 's',
            passType: PassTypeEnum::BOARDING_PASS,
            structure: new PassStructure(),
            changeSeatURL: 'https://example.com/seat',
            registerServiceAnimalURL: 'https://example.com/animal',
            requestWheelchairURL: 'https://example.com/wheelchair',
            orderFoodURL: 'https://example.com/food',
        );

        $data = WalletSerializerFactory::create()->normalize($pass);
        self::assertIsArray($data);
        self::assertAppleConforms($data);
        self::assertSame('https://example.com/seat', $data['changeSeatURL']);
        self::assertSame('https://example.com/animal', $data['registerServiceAnimalURL']);
        self::assertSame('https://example.com/wheelchair', $data['requestWheelchairURL']);
        self::assertSame('https://example.com/food', $data['orderFoodURL']);
        self::assertArrayNotHasKey('semantics', $data);
    }
}
