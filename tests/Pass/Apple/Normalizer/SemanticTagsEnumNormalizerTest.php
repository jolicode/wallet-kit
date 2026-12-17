<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Apple\Model\PassengerCapabilityEnum;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\TransitSecurityProgramEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SemanticTagsEnumNormalizerTest extends TestCase
{
    public function testEnumsAreNormalizedToApplesRawValues(): void
    {
        $tags = new SemanticTags(
            departureLocationSecurityPrograms: [TransitSecurityProgramEnum::TSA_PRE_CHECK, TransitSecurityProgramEnum::CLEAR],
            destinationLocationSecurityPrograms: [TransitSecurityProgramEnum::GLOBAL_ENTRY],
            passengerEligibleSecurityPrograms: [TransitSecurityProgramEnum::TSA_PRE_CHECK_TOUCHLESS_ID],
            passengerCapabilities: [PassengerCapabilityEnum::PRIORITY_BOARDING, PassengerCapabilityEnum::LAP_INFANT],
        );

        $data = BuilderTestSerializerFactory::create()->normalize($tags);

        self::assertSame([
            'departureLocationSecurityPrograms' => ['PKTransitSecurityProgramTSAPreCheck', 'PKTransitSecurityProgramCLEAR'],
            'destinationLocationSecurityPrograms' => ['PKTransitSecurityProgramGlobalEntry'],
            'passengerEligibleSecurityPrograms' => ['PKTransitSecurityProgramTSAPreCheckTouchlessID'],
            'passengerCapabilities' => ['PKPassengerCapabilityPriorityBoarding', 'PKPassengerCapabilityLapInfant'],
        ], $data);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEnumTags(): iterable
    {
        yield 'departureLocationSecurityPrograms' => ['departureLocationSecurityPrograms', 'PKTransitSecurityProgramTSAPreCheck'];
        yield 'destinationLocationSecurityPrograms' => ['destinationLocationSecurityPrograms', 'PKTransitSecurityProgramTSAPreCheck'];
        yield 'passengerEligibleSecurityPrograms' => ['passengerEligibleSecurityPrograms', 'PKTransitSecurityProgramTSAPreCheck'];
        yield 'passengerCapabilities' => ['passengerCapabilities', 'PKPassengerCapabilityCarryon'];
    }

    #[DataProvider('provideEnumTags')]
    public function testStringsAreRejected(string $tag, string $rawValue): void
    {
        /** @phpstan-ignore argument.type */
        $tags = new SemanticTags(...[$tag => [$rawValue]]);

        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessageMatches(\sprintf('/"%s" only takes .+ cases, string given/', $tag));

        BuilderTestSerializerFactory::create()->normalize($tags);
    }

    public function testCasesOfAnotherEnumAreRejected(): void
    {
        /** @phpstan-ignore argument.type */
        $tags = new SemanticTags(passengerCapabilities: [TransitSecurityProgramEnum::TSA_PRE_CHECK]);

        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage(\sprintf('only takes %s cases, %s given', PassengerCapabilityEnum::class, TransitSecurityProgramEnum::class));

        BuilderTestSerializerFactory::create()->normalize($tags);
    }

    public function testDenormalizeReturnsEnumCases(): void
    {
        $tags = BuilderTestSerializerFactory::create()->denormalize([
            'passengerEligibleSecurityPrograms' => ['PKTransitSecurityProgramCLEAR'],
            'passengerCapabilities' => ['PKPassengerCapabilityPreboarding'],
        ], SemanticTags::class);

        self::assertInstanceOf(SemanticTags::class, $tags);
        self::assertSame([TransitSecurityProgramEnum::CLEAR], $tags->passengerEligibleSecurityPrograms);
        self::assertSame([PassengerCapabilityEnum::PREBOARDING], $tags->passengerCapabilities);
    }

    public function testDenormalizeRejectsUnknownValues(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('unknown value "PKPassengerCapabilityTeleport"');

        BuilderTestSerializerFactory::create()->denormalize(['passengerCapabilities' => ['PKPassengerCapabilityTeleport']], SemanticTags::class);
    }
}
