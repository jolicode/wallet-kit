<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Samsung\SamsungRequestIdStore;
use Jolicode\WalletKit\Tests\Bundle\Support\InterleavingCachePool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class SamsungRequestIdStoreTest extends TestCase
{
    public function testSecondClaimIsADuplicate(): void
    {
        $store = new SamsungRequestIdStore(new ArrayAdapter());

        self::assertTrue($store->claim('0f3c2a7e9b1d4c5a8e6f7a9b0c1d2e3f', 60));
        self::assertFalse($store->claim('0f3c2a7e9b1d4c5a8e6f7a9b0c1d2e3f', 60));
        self::assertTrue($store->claim('another-request-id', 60));
    }

    public function testReleasedIdCanBeClaimedAgain(): void
    {
        $store = new SamsungRequestIdStore(new ArrayAdapter());

        self::assertTrue($store->claim('request-1', 60));
        $store->release('request-1');

        self::assertTrue($store->claim('request-1', 60));
        self::assertFalse($store->claim('request-1', 60));
    }

    public function testMarkSeenIsKeptAsAClaim(): void
    {
        $store = new SamsungRequestIdStore(new ArrayAdapter());

        self::assertTrue($store->markSeen('request-1', 60));
        self::assertFalse($store->claim('request-1', 60));
    }

    public function testWithoutCacheEverythingIsAccepted(): void
    {
        $store = new SamsungRequestIdStore();

        self::assertTrue($store->claim('request-1', 60));
        self::assertTrue($store->claim('request-1', 60));
        $store->release('request-1');
    }

    public function testLockMakesConcurrentClaimsAtomic(): void
    {
        // Two servers sharing the cache pool and the lock store (e.g. Redis).
        $pool = new InterleavingCachePool(new ArrayAdapter());
        $lockStore = new InMemoryStore();
        $server1 = new SamsungRequestIdStore($pool, lockFactory: new LockFactory($lockStore));
        $server2 = new SamsungRequestIdStore($pool, lockFactory: new LockFactory($lockStore));

        $secondClaim = null;
        $pool->onGetItem = static function () use ($server2, &$secondClaim): void {
            $secondClaim = $server2->claim('request-1', 60);
        };

        self::assertTrue($server1->claim('request-1', 60));
        self::assertFalse($secondClaim, 'The id is being claimed by server 1: server 2 must not process it too.');
        self::assertFalse($server2->claim('request-1', 60));
    }

    public function testBarePsr6PoolWithoutLockIsBestEffort(): void
    {
        $pool = new InterleavingCachePool(new ArrayAdapter());
        $server1 = new SamsungRequestIdStore($pool);
        $server2 = new SamsungRequestIdStore($pool);

        $secondClaim = null;
        $pool->onGetItem = static function () use ($server2, &$secondClaim): void {
            $secondClaim = $server2->claim('request-1', 60);
        };

        // Documented limitation: both servers claim the id.
        self::assertTrue($server1->claim('request-1', 60));
        self::assertTrue($secondClaim);
    }

    public function testSymfonyCachePoolClaimsThroughGet(): void
    {
        $pool = new CountingArrayAdapter();
        $server1 = new SamsungRequestIdStore($pool);
        $server2 = new SamsungRequestIdStore($pool);

        self::assertTrue($server1->claim('request-1', 60));
        self::assertFalse($server2->claim('request-1', 60));
        self::assertSame(2, $pool->getCalls, 'CacheInterface::get() runs the write only on a miss, under the pool lock.');
    }
}

/**
 * @internal
 */
final class CountingArrayAdapter extends ArrayAdapter
{
    public int $getCalls = 0;

    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        ++$this->getCalls;

        return parent::get($key, $callback, $beta, $metadata);
    }
}
