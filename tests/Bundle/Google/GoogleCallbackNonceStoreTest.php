<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Bundle\Google\GoogleCallbackNonceStore;
use Jolicode\WalletKit\Tests\Bundle\Support\InterleavingCachePool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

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

    public function testLockMakesConcurrentDeliveriesAtomic(): void
    {
        // Two servers sharing the cache pool and the lock store.
        $pool = new InterleavingCachePool(new ArrayAdapter());
        $lockStore = new InMemoryStore();
        $server1 = new GoogleCallbackNonceStore($pool, lockFactory: new LockFactory($lockStore));
        $server2 = new GoogleCallbackNonceStore($pool, lockFactory: new LockFactory($lockStore));
        $expTimeMillis = (time() + 60) * 1000;

        $secondDelivery = null;
        $pool->onGetItem = static function () use ($server2, $expTimeMillis, &$secondDelivery): void {
            $secondDelivery = $server2->markSeen('nonce', $expTimeMillis);
        };

        self::assertTrue($server1->markSeen('nonce', $expTimeMillis));
        self::assertFalse($secondDelivery, 'A delivery of a nonce being claimed elsewhere is a duplicate.');
        self::assertFalse($server2->markSeen('nonce', $expTimeMillis));
    }

    public function testNonceExpiresWithTheMessage(): void
    {
        $pool = new ArrayAdapter();
        $store = new GoogleCallbackNonceStore($pool);

        self::assertTrue($store->markSeen('nonce', (time() - 10) * 1000));
        self::assertTrue($store->markSeen('nonce', (time() - 10) * 1000), 'An entry expiring in the past is not kept.');
    }
}
