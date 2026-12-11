<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Pass\Apple\Model\PassengerCapabilityEnum;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\TransitSecurityProgramEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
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

    #[IgnoreDeprecations]
    public function testStringsStillWorkButAreDeprecated(): void
    {
        $this->expectUserDeprecationMessageMatches('/Passing the string "PKPassengerCapabilityCarryon" to a semantic tag typed with ".*PassengerCapabilityEnum" is deprecated/');

        $data = BuilderTestSerializerFactory::create()->normalize(new SemanticTags(passengerCapabilities: ['PKPassengerCapabilityCarryon']));

        self::assertSame(['passengerCapabilities' => ['PKPassengerCapabilityCarryon']], $data);
    }
}
