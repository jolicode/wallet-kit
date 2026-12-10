<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

/**
 * Target of the "Samsung Server APIs" (/wltex/…: Update/Cancel Notification, Send Notification…).
 *
 * Two documented routing modes:
 * - public domain: https://tsapi-card.walletsvc.samsung.com/{cc2}/wltex/…, where cc2 is the
 *   country code received in the Send Card State (Send Card Event) callback query;
 * - private domain: the "callback" URL received in the Send Card State (ADDED) payload
 *   (recommended when the partner allow-lists static IPs), without the cc2 prefix.
 *
 * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
 */
final class SamsungServerEndpoint
{
    public const PUBLIC_DOMAIN = 'https://tsapi-card.walletsvc.samsung.com';

    private function __construct(
        public readonly string $baseUrl,
        public readonly string $pathPrefix,
    ) {
    }

    /**
     * @param string|null $cc2 country code from Send Card State; null only for endpoints documented without it
     */
    public static function publicDomain(?string $cc2): self
    {
        if (null !== $cc2 && 1 !== preg_match('/^[A-Za-z]{2}$/', $cc2)) {
            throw new \InvalidArgumentException(\sprintf('Invalid Samsung cc2 country code "%s".', $cc2));
        }

        return new self(self::PUBLIC_DOMAIN, null === $cc2 ? '' : '/' . $cc2);
    }

    /**
     * @param string $callbackUrl the "callback" value of the Send Card State (ADDED) payload
     */
    public static function callback(string $callbackUrl): self
    {
        $parts = parse_url($callbackUrl);

        if (false === $parts || !\array_key_exists('scheme', $parts) || !\array_key_exists('host', $parts) || 'https' !== strtolower($parts['scheme'])) {
            throw new \InvalidArgumentException(\sprintf('Invalid Samsung callback URL "%s": an absolute https URL is expected.', $callbackUrl));
        }

        $baseUrl = 'https://' . $parts['host'] . (\array_key_exists('port', $parts) ? ':' . $parts['port'] : '');
        $pathPrefix = \array_key_exists('path', $parts) ? rtrim($parts['path'], '/') : '';

        return new self($baseUrl, $pathPrefix);
    }

    /**
     * Full request path (what the Authorization token must bind to).
     */
    public function path(string $apiPath): string
    {
        return $this->pathPrefix . $apiPath;
    }

    public function url(string $apiPath): string
    {
        return $this->baseUrl . $this->path($apiPath);
    }
}
