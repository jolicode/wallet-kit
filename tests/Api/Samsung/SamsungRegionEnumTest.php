<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SamsungRegionEnumTest extends TestCase
{
    /**
     * @return iterable<string, array{SamsungRegionEnum}>
     */
    public static function regions(): iterable
    {
        foreach (SamsungRegionEnum::cases() as $region) {
            yield $region->name => [$region];
        }
    }

    #[DataProvider('regions')]
    public function testEveryRegionUsesThePublicServiceDomain(SamsungRegionEnum $region): void
    {
        self::assertSame('https://tsapi-card.walletsvc.samsung.com', $region->getBaseUrl());
    }

    public function testOnlyKoreaPrefixesProvisioningPaths(): void
    {
        self::assertSame('/KR', SamsungRegionEnum::KR->getAtwPathPrefix());
        self::assertSame('', SamsungRegionEnum::EU->getAtwPathPrefix());
        self::assertSame('', SamsungRegionEnum::US->getAtwPathPrefix());
    }
}
