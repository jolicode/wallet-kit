<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Jolicode\WalletKit\Bundle\Internal\AtomicClaimStore;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Lock\LockFactory;

/**
 * Remembers callback nonces so duplicate deliveries of the same Google Wallet
 * callback are only dispatched once. Without a cache pool, deduplication is skipped.
 *
 * markSeen() is a set-if-absent (see AtomicClaimStore): atomic across servers with
 * a LockFactory on a shared lock store, per host with a Symfony cache pool, best
 * effort with a bare PSR-6 pool. A delivery arriving while the same nonce is being
 * claimed is a duplicate.
 */
final class GoogleCallbackNonceStore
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
     * @return bool false when the nonce was already seen (duplicate delivery)
     */
    public function markSeen(string $nonce, int $expTimeMillis): bool
    {
        if (null === $this->claims) {
            $this->logger->debug('Google Wallet callback nonce deduplication skipped: no cache pool available.');

            return true;
        }

        return $this->claims->claim(self::cacheKey($nonce), (new \DateTimeImmutable())->setTimestamp(intdiv($expTimeMillis, 1000) + 1));
    }

    /**
     * Forgets a nonce claimed by markSeen(), so that Google's retry of a callback
     * whose handling failed is dispatched again instead of being treated as a duplicate.
     */
    public function release(string $nonce): void
    {
        $this->claims?->release(self::cacheKey($nonce));
    }

    private static function cacheKey(string $nonce): string
    {
        return 'wallet_kit.google_nonce.' . hash('sha256', $nonce);
    }
}
