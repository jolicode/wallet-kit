<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Remembers the "x-request-id" of verified Samsung partner calls, so a replayed
 * (or retried) request is detected. Without a cache pool, deduplication is skipped.
 */
final class SamsungRequestIdStore
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ?CacheItemPoolInterface $cache = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @return bool false when the request id was already seen within $ttlSeconds
     */
    public function markSeen(string $requestId, int $ttlSeconds): bool
    {
        if (null === $this->cache) {
            $this->logger->debug('Samsung callback x-request-id deduplication skipped: no cache pool available.');

            return true;
        }

        $item = $this->cache->getItem('wallet_kit.samsung_request_id.' . hash('sha256', $requestId));

        if ($item->isHit()) {
            return false;
        }

        $item->set(true);
        $item->expiresAfter($ttlSeconds);
        $this->cache->save($item);

        return true;
    }
}
