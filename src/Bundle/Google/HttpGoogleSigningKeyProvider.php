<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches Google's root signing keys (https://pay.google.com/gp/m/issuer/keys)
 * and caches them according to the response's Cache-Control max-age, never
 * past the expiration of the last key.
 *
 * Keys are also kept in memory for at most $memoryTtlSeconds, and are fetched
 * again (at most once per MIN_REFETCH_INTERVAL_SECONDS) when none of the
 * known keys is still valid.
 */
final class HttpGoogleSigningKeyProvider implements GoogleSigningKeyProviderInterface
{
    public const DEFAULT_KEYS_URL = 'https://pay.google.com/gp/m/issuer/keys';
    public const MIN_REFETCH_INTERVAL_SECONDS = 60;

    private const PROTOCOL_VERSION = 'ECv2SigningOnly';
    private const DEFAULT_TTL_SECONDS = 3600;

    /** @var list<array{keyValue: string, keyExpiration: int|null}>|null */
    private ?array $memoized = null;
    private int $memoizedUntil = 0;
    private ?int $lastFetchAt = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $keysUrl = self::DEFAULT_KEYS_URL,
        private readonly ?CacheItemPoolInterface $cache = null,
        private readonly int $memoryTtlSeconds = self::DEFAULT_TTL_SECONDS,
    ) {
    }

    public function getRootKeys(): array
    {
        $keys = self::unexpired($this->loadKeys());

        // Every known key expired (stale cache or long-lived worker): ask Google again,
        // unless we just did, so that callbacks cannot hammer the endpoint.
        if ([] === $keys && $this->mayRefetch()) {
            $keys = self::unexpired($this->loadKeys(true));
        }

        return $keys;
    }

    /**
     * @param list<array{keyValue: string, keyExpiration: int|null}> $keys
     *
     * @return list<array{keyValue: string, keyExpiration: int|null}>
     */
    private static function unexpired(array $keys): array
    {
        $nowMs = (int) (microtime(true) * 1000);

        return array_values(array_filter(
            $keys,
            static fn (array $key): bool => null === $key['keyExpiration'] || $key['keyExpiration'] > $nowMs,
        ));
    }

    private function mayRefetch(): bool
    {
        return null === $this->lastFetchAt || time() - $this->lastFetchAt >= self::MIN_REFETCH_INTERVAL_SECONDS;
    }

    /**
     * @return list<array{keyValue: string, keyExpiration: int|null}>
     */
    private function loadKeys(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && null !== $this->memoized && time() < $this->memoizedUntil) {
            return $this->memoized;
        }

        $cache = $this->cache;
        $item = $cache?->getItem('wallet_kit.google_root_keys.' . hash('sha256', $this->keysUrl));

        if (!$forceRefresh && null !== $item && $item->isHit() && \is_array($item->get())) {
            /** @var list<array{keyValue: string, keyExpiration: int|null}> $cached */
            $cached = $item->get();
            $this->memoizedUntil = time() + $this->memoryTtlSeconds;

            return $this->memoized = $cached;
        }

        $this->lastFetchAt = time();
        $response = $this->httpClient->request('GET', $this->keysUrl);
        $data = json_decode($response->getContent(), true);
        $keys = [];

        if (\is_array($data) && \array_key_exists('keys', $data) && \is_array($data['keys'])) {
            foreach ($data['keys'] as $key) {
                if (!\is_array($key)
                    || !\array_key_exists('keyValue', $key) || !\is_string($key['keyValue'])
                    || !\array_key_exists('protocolVersion', $key) || self::PROTOCOL_VERSION !== $key['protocolVersion']
                ) {
                    continue;
                }

                $expiration = null;
                if (\array_key_exists('keyExpiration', $key) && is_numeric($key['keyExpiration'])) {
                    $expiration = (int) $key['keyExpiration'];
                }

                $keys[] = ['keyValue' => $key['keyValue'], 'keyExpiration' => $expiration];
            }
        }

        $maxAge = self::maxAge($response->getHeaders(false)['cache-control'] ?? []);
        $ttl = self::cacheTtl($maxAge, $keys, (int) (microtime(true) * 1000));

        if (null !== $cache && null !== $item) {
            if (null !== $ttl) {
                $item->set($keys);
                $item->expiresAfter($ttl);
                $cache->save($item);
            } elseif ($forceRefresh) {
                // Nothing worth caching: drop the stale entry so other workers fetch too.
                $cache->deleteItem($item->getKey());
            }
        }

        $this->memoizedUntil = time() + min($this->memoryTtlSeconds, $maxAge);

        return $this->memoized = $keys;
    }

    /**
     * How long fetched keys may stay in the shared cache: the response's max-age,
     * capped by the expiration of the longest-lived key.
     *
     * @param list<array{keyValue: string, keyExpiration: int|null}> $keys
     *
     * @return int|null null when nothing valid is worth caching
     */
    private static function cacheTtl(int $maxAge, array $keys, int $nowMs): ?int
    {
        $expirations = array_column($keys, 'keyExpiration');

        if (\in_array(null, $expirations, true)) {
            // A key without expiration: only max-age applies.
            return $maxAge;
        }

        $latestExpirationMs = [] === $expirations ? 0 : max($expirations);

        if ($latestExpirationMs <= $nowMs) {
            return null;
        }

        return max(1, min($maxAge, intdiv($latestExpirationMs - $nowMs, 1000)));
    }

    /**
     * @param list<string> $cacheControl
     */
    private static function maxAge(array $cacheControl): int
    {
        foreach ($cacheControl as $value) {
            if (1 === preg_match('/max-age=(\d+)/i', $value, $m)) {
                return (int) $m[1];
            }
        }

        return self::DEFAULT_TTL_SECONDS;
    }
}
