<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Internal\AtomicClaimStore;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Lock\LockFactory;

/**
 * Remembers the "x-request-id" of verified Samsung partner calls, so a replayed
 * (or retried) request is detected. Without a cache pool, deduplication is skipped.
 *
 * claim() atomically records an id and tells whether this caller is the first
 * (see AtomicClaimStore for the guarantees: atomic across servers with a shared
 * LockFactory, per host with a Symfony cache pool, best effort with a bare PSR-6
 * pool). The controller claims an id before processing the request and release()s
 * it when processing fails, so a retry of a failed request is processed again.
 */
final class SamsungRequestIdStore
{
    private readonly LoggerInterface $logger;
    private readonly ?AtomicClaimStore $claims;

    public function __construct(
        ?CacheItemPoolInterface $cache = null,
        ?LoggerInterface $logger = null,
        ?LockFactory $lockFactory = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->claims = null === $cache ? null : new AtomicClaimStore($cache, $lockFactory);
    }

    /**
     * @return bool true when this caller is the first to claim the id within $ttlSeconds, false for a replay
     */
    public function claim(string $requestId, int $ttlSeconds): bool
    {
        if (null === $this->claims) {
            $this->logger->debug('Samsung callback x-request-id deduplication skipped: no cache pool available.');

            return true;
        }

        return $this->claims->claim(self::cacheKey($requestId), $ttlSeconds);
    }

    /**
     * Forgets a claimed id, so that a retry of a request whose processing failed is processed again.
     */
    public function release(string $requestId): void
    {
        $this->claims?->release(self::cacheKey($requestId));
    }

    /**
     * @deprecated since 1.1, use claim() (and release() when processing fails)
     *
     * @return bool false when the request id was already seen within $ttlSeconds
     */
    public function markSeen(string $requestId, int $ttlSeconds): bool
    {
        return $this->claim($requestId, $ttlSeconds);
    }

    private static function cacheKey(string $requestId): string
    {
        return 'wallet_kit.samsung_request_id.' . hash('sha256', $requestId);
    }
}
