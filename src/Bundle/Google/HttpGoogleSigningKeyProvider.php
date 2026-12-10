<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches Google's root signing keys (https://pay.google.com/gp/m/issuer/keys)
 * and caches them according to the response's Cache-Control max-age.
 */
final class HttpGoogleSigningKeyProvider implements GoogleSigningKeyProviderInterface
{
    public const DEFAULT_KEYS_URL = 'https://pay.google.com/gp/m/issuer/keys';

    private const PROTOCOL_VERSION = 'ECv2SigningOnly';
    private const DEFAULT_TTL_SECONDS = 3600;

    /** @var list<array{keyValue: string, keyExpiration: int|null}>|null */
    private ?array $memoized = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $keysUrl = self::DEFAULT_KEYS_URL,
        private readonly ?CacheItemPoolInterface $cache = null,
    ) {
    }

    public function getRootKeys(): array
    {
        $nowMs = (int) (microtime(true) * 1000);

        return array_values(array_filter(
            $this->loadKeys(),
            static fn (array $key): bool => null === $key['keyExpiration'] || $key['keyExpiration'] > $nowMs,
        ));
    }

    /**
     * @return list<array{keyValue: string, keyExpiration: int|null}>
     */
    private function loadKeys(): array
    {
        if (null !== $this->memoized) {
            return $this->memoized;
        }

        $item = $this->cache?->getItem('wallet_kit.google_root_keys.' . hash('sha256', $this->keysUrl));

        if (null !== $item && $item->isHit() && \is_array($item->get())) {
            /** @var list<array{keyValue: string, keyExpiration: int|null}> $cached */
            $cached = $item->get();

            return $this->memoized = $cached;
        }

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

        if (null !== $item && [] !== $keys) {
            $item->set($keys);
            $item->expiresAfter(self::maxAge($response->getHeaders(false)['cache-control'] ?? []));
            $this->cache?->save($item);
        }

        return $this->memoized = $keys;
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
