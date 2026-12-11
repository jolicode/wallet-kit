<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Bundle\Google\GoogleCallbackNonceStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class GoogleCallbackNonceStoreTest extends TestCase
{
    public function testMarksSeenAndReleases(): void
    {
        $store = new GoogleCallbackNonceStore(new ArrayAdapter());
        $expTimeMillis = (time() + 60) * 1000;

        self::assertTrue($store->markSeen('nonce', $expTimeMillis));
        self::assertFalse($store->markSeen('nonce', $expTimeMillis));
        self::assertTrue($store->markSeen('other-nonce', $expTimeMillis));

        $store->release('nonce');

        self::assertTrue($store->markSeen('nonce', $expTimeMillis));
        self::assertFalse($store->markSeen('other-nonce', $expTimeMillis));
    }

    public function testWithoutCacheEveryDeliveryIsDispatched(): void
    {
        $store = new GoogleCallbackNonceStore();
        $expTimeMillis = (time() + 60) * 1000;

        self::assertTrue($store->markSeen('nonce', $expTimeMillis));
        self::assertTrue($store->markSeen('nonce', $expTimeMillis));

        $store->release('nonce');

        self::assertTrue($store->markSeen('nonce', $expTimeMillis));
    }
}
