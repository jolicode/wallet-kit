<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

/**
 * Verifies inbound "Partner API" calls from Samsung (Send Card State, Get Card Data).
 *
 * Samsung signs these requests with the Authorization JWS (RS256, per the
 * "REST API Authorization Token" spec) using Samsung's own private key; the
 * public certificate for verification is distributed through the Partner site.
 * The JWS header carries alg/cty/ver/partnerId/certificateId/utc, the payload
 * binds the call: {"API": {"method": …, "path": …}, "refId"?: …}.
 *
 * When no verification key is configured, requests are accepted and a notice
 * is logged — this is fail-open by design, but loudly documented (docs/bundle.md):
 * configure "samsung.publicKeyPath" to get fail-closed behavior.
 *
 * @see https://developer.samsung.com/wallet/securityauthentication/restapiauthorizationtoken.html
 */
final class SamsungNotificationVerifier
{
    private const MAX_CLOCK_SKEW_SECONDS = 300;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ?string $publicKeyPath,
        private readonly string $partnerId,
        private readonly string $certificateId,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function isVerificationEnabled(): bool
    {
        return null !== $this->publicKeyPath;
    }

    /**
     * @param string      $expectedMethod  HTTP method the token must be bound to
     * @param string      $expectedApiPath path relative to the Partner server URL, with
     *                                     its query string, e.g. "/cards/{cardId}/{refId}?cc2=FR&event=ADDED"
     * @param string|null $expectedRefId   when the payload carries a refId, it must match this one
     *
     * @return bool true when the request is verified (or verification is disabled)
     */
    public function verify(Request $request, string $expectedMethod, string $expectedApiPath, ?string $expectedRefId = null): bool
    {
        if (null === $this->publicKeyPath) {
            $this->logger->notice(
                'Samsung callback accepted without signature verification: no public key configured. Set wallet_kit.samsung.publicKeyPath.',
            );

            return true;
        }
        if (!\extension_loaded('openssl')) {
            throw new \LogicException('The openssl extension is required to verify Samsung notification signatures.');
        }

        $publicKey = self::loadPublicKey($this->publicKeyPath);

        if (null === $publicKey) {
            throw new \LogicException(\sprintf('Could not load Samsung public key from "%s".', $this->publicKeyPath));
        }

        $authorization = $request->headers->get('Authorization') ?? '';
        $jws = trim(str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : $authorization);
        $parts = explode('.', $jws);

        if (3 !== \count($parts)) {
            return false;
        }
        [$headB64, $payloadB64, $sigB64] = $parts;

        $header = json_decode(Jwt::base64UrlDecode($headB64), true);

        if (!\is_array($header) || !$this->isHeaderValid($header)) {
            return false;
        }

        $signature = Jwt::base64UrlDecode($sigB64);

        if ('' === $signature
            || 1 !== openssl_verify($headB64 . '.' . $payloadB64, $signature, $publicKey, \OPENSSL_ALGO_SHA256)
        ) {
            return false;
        }

        $payload = json_decode(Jwt::base64UrlDecode($payloadB64), true);

        if (!\is_array($payload)
            || !\array_key_exists('API', $payload) || !\is_array($payload['API'])
            || !\array_key_exists('method', $payload['API']) || !\is_string($payload['API']['method'])
            || !\array_key_exists('path', $payload['API']) || !\is_string($payload['API']['path'])
        ) {
            return false;
        }

        if (strtoupper($payload['API']['method']) !== strtoupper($expectedMethod)
            || !self::pathMatches($payload['API']['path'], $expectedApiPath)
        ) {
            return false;
        }

        // Kept separate from the path check so it can be loosened independently.
        if (null !== $expectedRefId && \array_key_exists('refId', $payload)
            && (!\is_scalar($payload['refId']) || (string) $payload['refId'] !== $expectedRefId)
        ) {
            return false;
        }

        return true;
    }

    /**
     * @param array<mixed> $header
     */
    private function isHeaderValid(array $header): bool
    {
        if (!\array_key_exists('alg', $header) || 'RS256' !== $header['alg']
            || !\array_key_exists('cty', $header) || 'AUTH' !== $header['cty']
            || !\array_key_exists('partnerId', $header) || $this->partnerId !== (string) $header['partnerId']
        ) {
            return false;
        }

        if (\array_key_exists('ver', $header) && '3' === (string) $header['ver']
            && (!\array_key_exists('certificateId', $header) || $this->certificateId !== (string) $header['certificateId'])
        ) {
            return false;
        }

        // Anti-replay: the header must carry a fresh utc (epoch milliseconds).
        if (!\array_key_exists('utc', $header)
            || !(\is_int($header['utc']) || (\is_string($header['utc']) && ctype_digit($header['utc'])))
        ) {
            return false;
        }

        $ageSeconds = (time() * 1000 - (int) $header['utc']) / 1000;

        return abs($ageSeconds) <= self::MAX_CLOCK_SKEW_SECONDS;
    }

    /**
     * Path parts must be identical. The token spec binds the path only, so a signed
     * path without query is accepted; when the signed path does carry a query, its
     * parameters must match the request's, regardless of order.
     */
    private static function pathMatches(string $signed, string $expected): bool
    {
        [$signedPath, $signedQuery] = array_pad(explode('?', $signed, 2), 2, '');
        [$expectedPath, $expectedQuery] = array_pad(explode('?', $expected, 2), 2, '');

        if ($signedPath !== $expectedPath) {
            return false;
        }

        if ('' === $signedQuery) {
            return true;
        }

        parse_str($signedQuery, $signedParams);
        parse_str($expectedQuery, $expectedParams);
        ksort($signedParams);
        ksort($expectedParams);

        return $signedParams == $expectedParams;
    }

    private static function loadPublicKey(string $path): ?\OpenSSLAsymmetricKey
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            return null;
        }

        $key = openssl_pkey_get_public($content);

        return false === $key ? null : $key;
    }
}
