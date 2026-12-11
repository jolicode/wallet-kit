<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Bundle\Google\HttpGoogleSigningKeyProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\CacheItem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HttpGoogleSigningKeyProviderTest extends TestCase
{
    public function testKeepsOnlyValidEcV2SigningOnlyKeysAndCaches(): void
    {
        $future = (string) ((time() + 3600) * 1000);
        $past = (string) ((time() - 3600) * 1000);
        $calls = 0;

        $client = new MockHttpClient(function () use (&$calls, $future, $past) {
            ++$calls;

            return new MockResponse(json_encode(['keys' => [
                ['keyValue' => 'valid', 'protocolVersion' => 'ECv2SigningOnly', 'keyExpiration' => $future],
                ['keyValue' => 'expired', 'protocolVersion' => 'ECv2SigningOnly', 'keyExpiration' => $past],
                ['keyValue' => 'other-protocol', 'protocolVersion' => 'ECv2', 'keyExpiration' => $future],
            ]]), ['response_headers' => ['cache-control' => 'public, max-age=600']]);
        });

        $cache = new ArrayAdapter();
        $expected = [['keyValue' => 'valid', 'keyExpiration' => (int) $future]];

        $fetched = (new HttpGoogleSigningKeyProvider($client, cache: $cache))->getRootKeys();
        // A fresh instance reads from the shared cache, not from Google again.
        $fromCache = (new HttpGoogleSigningKeyProvider($client, cache: $cache))->getRootKeys();

        self::assertSame($expected, $fetched);
        self::assertSame($expected, $fromCache);
        self::assertSame(1, $calls);
    }

    public function testRefetchesWhenCachedKeysAreAllExpired(): void
    {
        $future = (time() + 3600) * 1000;
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls, $future) {
            ++$calls;

            return self::keysResponse([['keyValue' => 'fresh', 'keyExpiration' => (string) $future]]);
        });

        // A cache entry written with a long max-age that outlived its keys.
        $cache = new ArrayAdapter();
        $item = $cache->getItem(self::cacheKey());
        $item->set([['keyValue' => 'stale', 'keyExpiration' => (time() - 60) * 1000]]);
        $cache->save($item);

        $expected = [['keyValue' => 'fresh', 'keyExpiration' => $future]];

        self::assertSame($expected, (new HttpGoogleSigningKeyProvider($client, cache: $cache))->getRootKeys());
        self::assertSame(1, $calls);
        // The shared cache now holds the fresh keys for the other workers.
        self::assertSame($expected, $cache->getItem(self::cacheKey())->get());
    }

    public function testRefetchesInMemoryKeysOnceTheyAllExpired(): void
    {
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls) {
            ++$calls;

            return self::keysResponse([['keyValue' => 'key-' . $calls, 'keyExpiration' => (string) ((time() + 3600) * 1000)]]);
        });

        $provider = new HttpGoogleSigningKeyProvider($client);

        self::assertNotSame([], $provider->getRootKeys());

        // Age the memoized key instead of sleeping until it expires.
        (new \ReflectionProperty($provider, 'memoized'))->setValue($provider, [
            ['keyValue' => 'key-1', 'keyExpiration' => (int) (microtime(true) * 1000) - 1],
        ]);

        // The only known key expired, but a refetch happened less than a minute ago: no new request.
        self::assertSame([], $provider->getRootKeys());
        self::assertSame(1, $calls);

        // Once the refetch interval has elapsed, the keys are fetched again.
        (new \ReflectionProperty($provider, 'lastFetchAt'))->setValue($provider, time() - HttpGoogleSigningKeyProvider::MIN_REFETCH_INTERVAL_SECONDS);

        self::assertSame('key-2', $provider->getRootKeys()[0]['keyValue']);
        self::assertSame(2, $calls);
    }

    public function testDoesNotRefetchInALoopWhenUpstreamOnlyHasExpiredKeys(): void
    {
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls) {
            ++$calls;

            return self::keysResponse([['keyValue' => 'expired', 'keyExpiration' => (string) ((time() - 60) * 1000)]]);
        });

        $cache = new ArrayAdapter();
        $provider = new HttpGoogleSigningKeyProvider($client, cache: $cache);

        $first = $provider->getRootKeys();
        $second = $provider->getRootKeys();

        self::assertSame([], $first);
        self::assertSame([], $second);
        self::assertSame(1, $calls);
        // Expired keys are not worth caching.
        self::assertFalse($cache->getItem(self::cacheKey())->isHit());
    }

    public function testMemoryLifetimeIsBounded(): void
    {
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls) {
            ++$calls;

            return self::keysResponse([['keyValue' => 'valid', 'keyExpiration' => (string) ((time() + 3600) * 1000)]]);
        });

        $cache = new ArrayAdapter();
        $provider = new HttpGoogleSigningKeyProvider($client, cache: $cache, memoryTtlSeconds: 0);

        $provider->getRootKeys();
        $cache->clear();
        $provider->getRootKeys();

        self::assertSame(2, $calls);
    }

    #[DataProvider('cacheTtlCases')]
    public function testCacheTtlIsTheShorterOfMaxAgeAndKeyLifetime(int $keyLifetime, int $maxAge, int $expectedTtl): void
    {
        $client = new MockHttpClient(self::keysResponse(
            [['keyValue' => 'key', 'keyExpiration' => (string) ((time() + $keyLifetime) * 1000)]],
            'public, max-age=' . $maxAge,
        ));

        $cache = new ArrayAdapter();
        (new HttpGoogleSigningKeyProvider($client, cache: $cache))->getRootKeys();

        $expiry = $cache->getItem(self::cacheKey())->getMetadata()[CacheItem::METADATA_EXPIRY] ?? null;

        self::assertNotNull($expiry);
        self::assertLessThanOrEqual(time() + $expectedTtl + 1, $expiry);
        self::assertGreaterThan(time() + $expectedTtl - 5, $expiry);
    }

    public static function cacheTtlCases(): iterable
    {
        yield 'capped by key expiration' => [10, 345_600, 10];
        yield 'max-age when keys outlive it' => [86_400, 600, 600];
    }

    /**
     * @param list<array{keyValue: string, keyExpiration: string}> $keys
     */
    private static function keysResponse(array $keys, string $cacheControl = 'public, max-age=600'): MockResponse
    {
        return new MockResponse(
            json_encode(['keys' => array_map(static fn (array $key): array => $key + ['protocolVersion' => 'ECv2SigningOnly'], $keys)]),
            ['response_headers' => ['cache-control' => $cacheControl]],
        );
    }

    private static function cacheKey(): string
    {
        return 'wallet_kit.google_root_keys.' . hash('sha256', HttpGoogleSigningKeyProvider::DEFAULT_KEYS_URL);
    }
}
