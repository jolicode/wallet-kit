<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Samsung\SamsungRequestIdStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class SamsungRequestIdStoreTest extends TestCase
{
    public function testSecondSightingIsADuplicate(): void
    {
        $store = new SamsungRequestIdStore(new ArrayAdapter());

        self::assertTrue($store->markSeen('0f3c2a7e9b1d4c5a8e6f7a9b0c1d2e3f', 60));
        self::assertFalse($store->markSeen('0f3c2a7e9b1d4c5a8e6f7a9b0c1d2e3f', 60));
        self::assertTrue($store->markSeen('another-request-id', 60));
    }

    public function testWithoutCacheEverythingIsAccepted(): void
    {
        $store = new SamsungRequestIdStore();

        self::assertTrue($store->markSeen('request-1', 60));
        self::assertTrue($store->markSeen('request-1', 60));
    }
}
