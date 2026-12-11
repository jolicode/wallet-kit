<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

use Jolicode\WalletKit\Exception\Api\InvalidSamsungCallbackUrlException;
use Jolicode\WalletKit\Exception\Api\InvalidSamsungServerEndpointException;

/**
 * Target of the "Samsung Server APIs" (/wltex/…: Update/Cancel Notification, Send Notification…).
 *
 * Two documented routing modes:
 * - public domain: https://tsapi-card.walletsvc.samsung.com/{cc2}/wltex/…, where cc2 is the
 *   country code received in the Send Card State (Send Card Event) callback query;
 * - private domain: the "callback" URL received in the Send Card State (ADDED) payload
 *   (recommended when the partner allow-lists static IPs), without the cc2 prefix.
 *
 * The "callback" URL arrives in the unsigned body of Send Card State, while the calls
 * sent to it carry the partner's signed Authorization token: its host must be on an
 * allowlist (by default any subdomain of walletsvc.samsung.com, the domain of both the
 * public endpoint and the documented callback example "https://us-tsapi.walletsvc.samsung.com").
 *
 * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
 */
final class SamsungServerEndpoint
{
    public const PUBLIC_DOMAIN = 'https://tsapi-card.walletsvc.samsung.com';

    /**
     * Hosts allowed for the private domain "callback" URL when none are configured.
     */
    public const DEFAULT_ALLOWED_HOSTS = ['*.walletsvc.samsung.com'];

    private function __construct(
        public readonly string $baseUrl,
        public readonly string $pathPrefix,
    ) {
    }

    /**
     * @param string|null $cc2 country code from Send Card State; null only for endpoints documented without it
     *
     * @throws InvalidSamsungServerEndpointException when $cc2 is not a two-letter code
     */
    public static function publicDomain(?string $cc2): self
    {
        if (null !== $cc2 && 1 !== preg_match('/^[A-Za-z]{2}$/', $cc2)) {
            throw new InvalidSamsungServerEndpointException(\sprintf('Invalid Samsung cc2 country code "%s".', $cc2));
        }

        return new self(self::PUBLIC_DOMAIN, null === $cc2 ? '' : '/' . $cc2);
    }

    /**
     * @param string       $callbackUrl  the "callback" value of the Send Card State (ADDED) payload
     * @param list<string> $allowedHosts exact host names ("us-tsapi.walletsvc.samsung.com") or
     *                                   wildcards ("*.walletsvc.samsung.com": any subdomain, at any
     *                                   depth, but not "walletsvc.samsung.com" itself), case-insensitive
     *
     * @throws InvalidSamsungCallbackUrlException when the URL is not https, carries credentials or its host is not allowed
     */
    public static function callback(string $callbackUrl, array $allowedHosts = self::DEFAULT_ALLOWED_HOSTS): self
    {
        $parts = parse_url($callbackUrl);

        if (false === $parts || !\array_key_exists('scheme', $parts) || !\array_key_exists('host', $parts) || 'https' !== strtolower($parts['scheme'])) {
            throw new InvalidSamsungCallbackUrlException(\sprintf('Invalid Samsung callback URL "%s": an absolute https URL is expected.', $callbackUrl));
        }

        if (\array_key_exists('user', $parts) || \array_key_exists('pass', $parts)) {
            throw new InvalidSamsungCallbackUrlException(\sprintf('Invalid Samsung callback URL "%s": credentials are not allowed.', $callbackUrl));
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        if (!self::isHostAllowed($host, $allowedHosts)) {
            throw new InvalidSamsungCallbackUrlException(\sprintf('Samsung callback URL "%s" rejected: host "%s" is not allowed (allowed: %s).', $callbackUrl, $host, [] === $allowedHosts ? 'none' : implode(', ', $allowedHosts)));
        }

        $baseUrl = 'https://' . $host . (\array_key_exists('port', $parts) ? ':' . $parts['port'] : '');
        $pathPrefix = \array_key_exists('path', $parts) ? rtrim($parts['path'], '/') : '';

        return new self($baseUrl, $pathPrefix);
    }

    /**
     * @param list<string> $allowedHosts see callback()
     */
    public static function isHostAllowed(string $host, array $allowedHosts): bool
    {
        $host = strtolower(rtrim($host, '.'));

        if ('' === $host) {
            return false;
        }

        foreach ($allowedHosts as $allowed) {
            $allowed = strtolower(trim($allowed));

            if (str_starts_with($allowed, '*.')) {
                $suffix = substr($allowed, 1); // ".walletsvc.samsung.com"

                if (\strlen($host) > \strlen($suffix) && str_ends_with($host, $suffix)) {
                    return true;
                }
            } elseif ('' !== $allowed && $host === $allowed) {
                return true;
            }
        }

        return false;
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
