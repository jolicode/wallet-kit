<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Internal;

use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Set-if-absent on a cache pool: claim() returns true for exactly one caller per key
 * (until the entry expires or is released), as atomically as the backends allow:
 *
 *  1. with a LockFactory: the check and the write run under a per-key lock, acquired
 *     without blocking — a key locked by another caller is being claimed right now, so
 *     it is reported as already claimed. Atomic across servers when the lock store is
 *     shared (Redis, database…), per host with a local one (flock, semaphore);
 *  2. else, with a pool implementing Symfony's CacheInterface: get() runs the callback
 *     only on a miss, under the pool's stampede lock (Symfony's LockRegistry: per host);
 *  3. else (bare PSR-6 pool): best effort, two concurrent callers may both claim a key.
 *
 * @internal
 */
final class AtomicClaimStore
{
    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly ?LockFactory $lockFactory = null,
    ) {
    }

    public function claim(string $key, \DateTimeInterface|int $expiry): bool
    {
        if (null !== $this->lockFactory) {
            $lock = $this->lockFactory->createLock($key, 30.0);

            if (!$lock->acquire(false)) {
                return false;
            }

            try {
                return $this->checkAndSave($key, $expiry);
            } finally {
                $lock->release();
            }
        }

        if ($this->cache instanceof CacheInterface) {
            $claimed = false;

            // beta 0: no probabilistic early recomputation, the callback only runs on a miss.
            $this->cache->get($key, static function (CacheItemInterface $item) use (&$claimed, $expiry): bool {
                self::expire($item, $expiry);
                $claimed = true;

                return true;
            }, 0.0);

            return $claimed;
        }

        return $this->checkAndSave($key, $expiry);
    }

    public function release(string $key): void
    {
        $this->cache->deleteItem($key);
    }

    private function checkAndSave(string $key, \DateTimeInterface|int $expiry): bool
    {
        $item = $this->cache->getItem($key);

        if ($item->isHit()) {
            return false;
        }

        $item->set(true);
        self::expire($item, $expiry);

        // A failed write must not turn the first delivery into a "duplicate".
        $this->cache->save($item);

        return true;
    }

    private static function expire(CacheItemInterface $item, \DateTimeInterface|int $expiry): void
    {
        if ($expiry instanceof \DateTimeInterface) {
            $item->expiresAt($expiry);
        } else {
            $item->expiresAfter($expiry);
        }
    }
}
