<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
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
 * Binding: the spec defines "API.path" as the HTTP path of the request, path only
 * (no scheme, host or query), and validators must check it against the received
 * request. The signed path is therefore compared with the received path (base URL
 * + path info, so a trusted X-Forwarded-Prefix is honored); a query string in the
 * signed path is ignored. Samsung's exact convention is not confirmed: the path
 * relative to the Partner server URL ("/cards/{cardId}/{refId}") is accepted only
 * when $acceptRelativePath is enabled.
 *
 * The header "certificateId" identifies the certificate Samsung signed with, not
 * the partner's: it is only checked when $expectedCertificateId is configured.
 * The header "utc" must be within ±$maxClockSkewSeconds of the server clock.
 *
 * Fail closed: when no verification key is configured, every request is rejected
 * (and an error logged), unless $allowUnverified is enabled — a development-only
 * escape hatch ("samsung.callback.allowUnverifiedRequests") that accepts unsigned
 * calls and logs a warning for each of them. $allowUnverified never relaxes the
 * checks once a key is configured.
 *
 * @see https://developer.samsung.com/wallet/securityauthentication/restapiauthorizationtoken.html
 */
final class SamsungNotificationVerifier
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ?string $publicKeyPath,
        private readonly string $partnerId,
        private readonly ?string $expectedCertificateId = null,
        private readonly int $maxClockSkewSeconds = 30,
        private readonly bool $acceptRelativePath = false,
        ?LoggerInterface $logger = null,
        private readonly bool $allowUnverified = false,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function isVerificationEnabled(): bool
    {
        return null !== $this->publicKeyPath;
    }

    /**
     * @param string      $expectedMethod HTTP method the token must be bound to
     * @param string|null $relativePath   path relative to the Partner server URL, e.g. "/cards/{cardId}/{refId}",
     *                                    accepted as signed path only when $acceptRelativePath is enabled
     * @param string|null $expectedRefId  when the payload carries a refId, it must match this one
     *
     * @return bool true when the request is verified (or, without a key, when unverified requests are allowed)
     */
    public function verify(Request $request, string $expectedMethod, ?string $relativePath = null, ?string $expectedRefId = null): bool
    {
        if (null === $this->publicKeyPath) {
            if ($this->allowUnverified) {
                $this->logger->warning(
                    'Samsung callback accepted without signature verification: no public key configured and wallet_kit.samsung.callback.allowUnverifiedRequests is enabled (development only).',
                );

                return true;
            }

            $this->logger->error(
                'Samsung callback rejected: no public key configured to verify its signature. Set wallet_kit.samsung.publicKeyPath.',
            );

            return false;
        }
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The openssl extension is required to verify Samsung notification signatures.');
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
            || !$this->pathMatches($payload['API']['path'], $request->getBaseUrl() . $request->getPathInfo(), $relativePath)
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

        if (null !== $this->expectedCertificateId
            && (!\array_key_exists('certificateId', $header) || !\is_scalar($header['certificateId'])
                || $this->expectedCertificateId !== (string) $header['certificateId'])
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

        return abs($ageSeconds) <= $this->maxClockSkewSeconds;
    }

    /**
     * The spec binds the path only: a query string in the signed path is ignored.
     */
    private function pathMatches(string $signed, string $receivedPath, ?string $relativePath): bool
    {
        $signedPath = explode('?', $signed, 2)[0];

        if ($signedPath === $receivedPath) {
            return true;
        }

        return $this->acceptRelativePath && null !== $relativePath && $signedPath === $relativePath;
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
