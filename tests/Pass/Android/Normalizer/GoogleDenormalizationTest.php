<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgramMerchantSignupInfo;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\SharedDataTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class GoogleDenormalizationTest extends TestCase
{
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testGoogleResponseDenormalizesIgnoringUnknownKeys(): void
    {
        $object = $this->serializer->denormalize([
            'kind' => 'walletobjects#genericObject',
            'id' => '3388000000012345.member-1',
            'classId' => '3388000000012345.member',
            'state' => 'active',
            'hexBackgroundColor' => '#4285F4',
            'version' => '1',
            'hasUsers' => true,
            'barcode' => ['kind' => 'walletobjects#barcode', 'type' => 'QR_CODE', 'value' => 'abc'],
            'cardTitle' => ['kind' => 'walletobjects#localizedString', 'defaultValue' => ['kind' => 'walletobjects#translatedString', 'language' => 'en', 'value' => 'Title']],
            'textModulesData' => [['header' => 'H', 'body' => 'B', 'id' => 't1']],
            'groupingInfo' => ['sortIndex' => '3', 'groupingId' => 'g'],
        ], GenericObject::class);

        self::assertSame('3388000000012345.member-1', $object->id);
        self::assertSame(StateEnum::ACTIVE, $object->state, 'deprecated lowercase aliases are accepted');
        self::assertSame('#4285f4', $object->hexBackgroundColor?->hex());
        self::assertSame(BarcodeTypeEnum::QR_CODE, $object->barcode?->type);
        self::assertSame('Title', $object->cardTitle?->defaultValue?->value);
        self::assertSame('B', $object->textModulesData[0]->body ?? null);
        self::assertSame(3, $object->groupingInfo?->sortIndex, 'int32 sent as a string is accepted');
    }

    public function testUnknownEnumValuesAreKeptAndNormalizedBack(): void
    {
        $data = [
            'id' => '1.c',
            'issuerName' => 'Acme',
            'reviewStatus' => 'FUTURE_STATUS',
            'transitType' => 'HOVERCRAFT',
        ];
        $class = $this->serializer->denormalize($data, TransitClass::class);

        self::assertSame('FUTURE_STATUS', $class->reviewStatus);
        self::assertSame('HOVERCRAFT', $class->transitType);
        self::assertSame('HOVERCRAFT', $this->serializer->normalize($class)['transitType'] ?? null);

        $signup = $this->serializer->denormalize(['signupSharedDatas' => ['FIRST_NAME', 'FAVOURITE_COLOR']], DiscoverableProgramMerchantSignupInfo::class);
        self::assertSame([SharedDataTypeEnum::FIRST_NAME, 'FAVOURITE_COLOR'], $signup->signupSharedDatas);
        self::assertSame(['signupSharedDatas' => ['FIRST_NAME', 'FAVOURITE_COLOR']], $this->serializer->normalize($signup));
    }

    public function testMissingRequiredKeyThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('Google Wallet "LoyaltyObject" requires the "classId" key.');

        $this->serializer->denormalize(['id' => '1.o'], LoyaltyObject::class);
    }

    public function testWrongTypeThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);

        $this->serializer->denormalize(['id' => '1.o', 'classId' => '1.c', 'textModulesData' => 'nope'], GenericObject::class);
    }
}
