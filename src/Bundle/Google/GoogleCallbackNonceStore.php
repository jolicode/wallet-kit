<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Remembers callback nonces so duplicate deliveries of the same Google Wallet
 * callback are only dispatched once. Without a cache pool, deduplication is skipped.
 */
final class GoogleCallbackNonceStore
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ?CacheItemPoolInterface $cache = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @return bool false when the nonce was already seen (duplicate delivery)
     */
    public function markSeen(string $nonce, int $expTimeMillis): bool
    {
        if (null === $this->cache) {
            $this->logger->debug('Google Wallet callback nonce deduplication skipped: no cache pool available.');

            return true;
        }

        $item = $this->cache->getItem(self::cacheKey($nonce));

        if ($item->isHit()) {
            return false;
        }

        $item->set(true);
        $item->expiresAt((new \DateTimeImmutable())->setTimestamp(intdiv($expTimeMillis, 1000) + 1));
        $this->cache->save($item);

        return true;
    }

    /**
     * Forgets a nonce claimed by markSeen(), so that Google's retry of a callback
     * whose handling failed is dispatched again instead of being treated as a duplicate.
     */
    public function release(string $nonce): void
    {
        if (null === $this->cache) {
            return;
        }

        $this->cache->deleteItem(self::cacheKey($nonce));
    }

    private static function cacheKey(string $nonce): string
    {
        return 'wallet_kit.google_nonce.' . hash('sha256', $nonce);
    }
}
