<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Apple\Model\DataDetectorTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassengerCapabilityEnum;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Jolicode\WalletKit\Pass\Apple\Model\PersonalizationFieldEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\TransitSecurityProgramEnum;
use Jolicode\WalletKit\Pass\Apple\Model\TransitTypeEnum;
use Jolicode\WalletKit\Tests\Builder\ModelPopulator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class PassDenormalizerTest extends TestCase
{
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testFullyPopulatedPassRoundTrips(): void
    {
        $relevantDate = static fn (): RelevantDate => RelevantDate::between('2026-01-01T10:00:00Z', '2026-01-01T12:00:00Z');
        $pass = (new ModelPopulator([
            RelevantDate::class => $relevantDate,
            // The populator fills enum-or-string lists with plain strings (a deprecated form); use real cases.
            SemanticTags::class => static function () use ($relevantDate): SemanticTags {
                $tags = (new ModelPopulator([RelevantDate::class => $relevantDate]))->populate(SemanticTags::class);
                $tags->departureLocationSecurityPrograms = [TransitSecurityProgramEnum::CLEAR];
                $tags->destinationLocationSecurityPrograms = [TransitSecurityProgramEnum::GLOBAL_ENTRY];
                $tags->passengerEligibleSecurityPrograms = [TransitSecurityProgramEnum::TSA_PRE_CHECK];
                $tags->passengerCapabilities = [PassengerCapabilityEnum::LAP_INFANT];

                return $tags;
            },
        ]))->populate(Pass::class);

        $json = $this->serializer->serialize($pass, 'json');
        $decoded = $this->serializer->deserialize($json, Pass::class, 'json');

        self::assertInstanceOf(Pass::class, $decoded);
        self::assertJsonStringEqualsJsonString($json, $this->serializer->serialize($decoded, 'json'));
    }

    public function testPersonalizationRoundTrips(): void
    {
        $json = '{"requiredPersonalizationFields":["PKPassPersonalizationFieldName","PKPassPersonalizationFieldEmailAddress"],"description":"Join","termsAndConditions":"T&C"}';

        $personalization = $this->serializer->deserialize($json, Personalization::class, 'json');

        self::assertSame([PersonalizationFieldEnum::NAME, PersonalizationFieldEnum::EMAIL_ADDRESS], $personalization->requiredPersonalizationFields);
        self::assertJsonStringEqualsJsonString($json, $this->serializer->serialize($personalization, 'json'));
    }

    /**
     * @return iterable<string, array{PassTypeEnum}>
     */
    public static function styles(): iterable
    {
        foreach (PassTypeEnum::cases() as $style) {
            yield $style->value => [$style];
        }
    }

    #[DataProvider('styles')]
    public function testStyleKeyBecomesPassTypeAndStructure(PassTypeEnum $style): void
    {
        $pass = $this->denormalize([
            $style->value => [
                'transitType' => 'PKTransitTypeTrain',
                'primaryFields' => [['key' => 'name', 'label' => 'NAME', 'value' => 'Rex']],
                'footerFields' => [['key' => 'footer', 'value' => 'Doggy Day Care']],
            ],
        ]);

        self::assertSame($style, $pass->passType);
        self::assertSame(TransitTypeEnum::TRAIN, $pass->structure->transitType);
        self::assertSame('Rex', $pass->structure->primaryFields[0]->value);
        self::assertSame('Doggy Day Care', $pass->structure->footerFields[0]->value);
    }

    public function testEmptyStyleDictionaryDecodedAsList(): void
    {
        $pass = $this->serializer->deserialize('{"formatVersion":1,"passTypeIdentifier":"pass.x","serialNumber":"s","teamIdentifier":"T","organizationName":"O","description":"D","posterGeneric":{}}', Pass::class, 'json');

        self::assertSame(PassTypeEnum::POSTER_GENERIC, $pass->passType);
        self::assertSame([], $pass->structure->primaryFields);
    }

    public function testDesignerExtrasAndColorForms(): void
    {
        $pass = $this->denormalize([
            'generic' => [],
            'backgroundColor' => 'rgb(25,25,28)',
            'foregroundColor' => '#FCFAF1',
            'labelColor' => '#f0a',
            'stripColor' => 'rgb( 1 , 2 , 3 )',
            'logoSymbolName' => 'pawprint.fill',
            'featuredActions' => [['identifier' => 'action-1', 'type' => 'viewMembership', 'url' => 'https://example.com/m']],
            'unknownFutureKey' => ['ignored' => true],
        ]);

        self::assertSame('rgb(25, 25, 28)', $pass->backgroundColor?->rgb());
        self::assertSame('#fcfaf1', $pass->foregroundColor?->hex());
        self::assertSame('#ff00aa', $pass->labelColor?->hex());
        self::assertSame('rgb(1, 2, 3)', $pass->stripColor?->rgb());
        self::assertSame('pawprint.fill', $pass->logoSymbolName);
        self::assertSame('viewMembership', $pass->featuredActions[0]->type ?? null);
    }

    public function testLegacyBarcodeIsUsedWhenBarcodesIsAbsent(): void
    {
        $pass = $this->denormalize([
            'generic' => [],
            'barcode' => ['format' => 'PKBarcodeFormatPDF417', 'message' => 'M-1', 'messageEncoding' => 'iso-8859-1'],
        ]);

        self::assertCount(1, $pass->barcodes);
        self::assertSame(BarcodeFormatEnum::PDF417, $pass->barcodes[0]->format);
        self::assertNull($pass->barcodes[0]->altText);
    }

    public function testFieldScalarsAndEnumLists(): void
    {
        $pass = $this->denormalize([
            'storeCard' => [
                'primaryFields' => [['key' => 'balance', 'value' => 21.5, 'currencyCode' => 'EUR', 'dataDetectorTypes' => ['PKDataDetectorTypeLink']]],
            ],
            'semantics' => [
                'flightNumber' => '815',
                'passengerCapabilities' => ['PKPassengerCapabilityPreboarding'],
                'seats' => [['seatNumber' => '12A']],
            ],
        ]);

        $field = $pass->structure->primaryFields[0];
        self::assertSame(21.5, $field->value);
        self::assertSame([DataDetectorTypeEnum::LINK], $field->dataDetectorTypes);
        self::assertSame(815, $pass->semantics?->flightNumber);
        self::assertSame('12A', $pass->semantics->seats[0]->seatNumber ?? null);
    }

    public function testMissingStyleKeyFails(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('exactly one style key');

        $this->denormalize([]);
    }

    public function testTwoStyleKeysFail(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('generic and storeCard found');

        $this->denormalize(['generic' => [], 'storeCard' => []]);
    }

    public function testMissingRequiredKeyNamesIt(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('"Field" requires the "key" key');

        $this->denormalize(['generic' => ['primaryFields' => [['value' => 'x']]]]);
    }

    public function testUnknownEnumValueNamesThePath(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('"Barcode.format" has an unknown value "PKBarcodeFormatNope"');

        $this->denormalize(['generic' => [], 'barcodes' => [['format' => 'PKBarcodeFormatNope', 'message' => 'm', 'messageEncoding' => 'utf-8']]]);
    }

    public function testWrongScalarTypeFails(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('"Pass.voided" must be a boolean');

        $this->denormalize(['generic' => [], 'voided' => 'yes']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function denormalize(array $data): Pass
    {
        return $this->serializer->denormalize($data + [
            'formatVersion' => 1,
            'passTypeIdentifier' => 'pass.com.example',
            'serialNumber' => 'S-1',
            'teamIdentifier' => 'ABCDE12345',
            'organizationName' => 'Example',
            'description' => 'Example pass',
        ], Pass::class);
    }
}
