<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Api\Auth\ApnsAuthenticatorInterface;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtAuthenticator;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Exception\Api\HttpRequestException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class ApplePushNotifier
{
    private const PRODUCTION_HOST = 'https://api.push.apple.com';
    private const SANDBOX_HOST = 'https://api.sandbox.push.apple.com';

    private readonly ApnsAuthenticatorInterface $authenticator;

    private readonly bool $sandbox;

    /**
     * @param AppleApnsJwtProvider|ApnsAuthenticatorInterface $authenticator token-based (p8 JWT) or certificate-based
     *                                                                       (pass type certificate, mutual TLS) APNs
     *                                                                       authentication; a JWT provider is wrapped
     *                                                                       in AppleApnsJwtAuthenticator
     * @param bool|null                                       $sandbox       deprecated: pass update pushes only work
     *                                                                       in the production environment
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        AppleApnsJwtProvider|ApnsAuthenticatorInterface $authenticator,
        ?bool $sandbox = null,
    ) {
        $this->authenticator = $authenticator instanceof AppleApnsJwtProvider
            ? new AppleApnsJwtAuthenticator($authenticator)
            : $authenticator;

        if (null !== $sandbox) {
            trigger_deprecation('jolicode/wallet-kit', '1.1', 'The "$sandbox" argument of "%s" is deprecated and will be removed in 2.0: Apple Wallet pass update pushes only work in the production APNs environment.', self::class);
        }

        $this->sandbox = true === $sandbox;
    }

    /**
     * Transport failures (DNS, connection reset, timeout…) are reported as an
     * ApnsPushResponse with status 0 (see ApnsPushResponse::transportFailure()),
     * never thrown.
     */
    public function sendUpdateNotification(string $pushToken, string $passTypeId, ?ApnsPushOptions $options = null): ApnsPushResponse
    {
        return $this->readResponse($pushToken, $passTypeId, $options, $this->trySendRequest($pushToken, $passTypeId, $options));
    }

    /**
     * @param string[] $pushTokens
     *
     * @return ApnsPushResponse[] one response per input token, input order preserved
     */
    public function sendBatchUpdateNotifications(array $pushTokens, string $passTypeId, ?ApnsPushOptions $options = null): array
    {
        if ([] === $pushTokens) {
            return [];
        }

        // Fire all requests first (they run concurrently), then read every response.
        // A transport failure — eager (request) or lazy (response) — never sinks the
        // whole batch: it is recorded as a failed response for that token only.
        /** @var list<ResponseInterface|ApnsPushResponse> $responses */
        $responses = [];
        foreach ($pushTokens as $pushToken) {
            $responses[] = $this->trySendRequest($pushToken, $passTypeId, $options);
        }

        $results = [];
        foreach (array_values($pushTokens) as $i => $pushToken) {
            $results[] = $this->readResponse($pushToken, $passTypeId, $options, $responses[$i]);
        }

        return $results;
    }

    /**
     * Reads the response and transparently handles the one recoverable APNs
     * failure: an expired provider token — when the authenticator can refresh
     * its credentials (the JWT is re-minted), the push is retried once.
     */
    private function readResponse(string $pushToken, string $passTypeId, ?ApnsPushOptions $options, ResponseInterface|ApnsPushResponse $response): ApnsPushResponse
    {
        $result = $this->tryBuildResponse($pushToken, $response);

        if (403 === $result->getStatusCode() && 'ExpiredProviderToken' === $result->getErrorReason() && $this->authenticator->onExpiredProviderToken()) {
            $retry = $this->tryBuildResponse($pushToken, $this->trySendRequest($pushToken, $passTypeId, $options));

            if (!($retry->isFailed() && 'ExpiredProviderToken' === $retry->getErrorReason())) {
                return $retry;
            }
        }

        return $result;
    }

    private function trySendRequest(string $pushToken, string $passTypeId, ?ApnsPushOptions $options): ResponseInterface|ApnsPushResponse
    {
        try {
            return $this->sendRequest($pushToken, $passTypeId, $options);
        } catch (HttpRequestException $e) {
            return ApnsPushResponse::transportFailure($pushToken, $e->getMessage());
        }
    }

    private function tryBuildResponse(string $pushToken, ResponseInterface|ApnsPushResponse $response): ApnsPushResponse
    {
        if ($response instanceof ApnsPushResponse) {
            return $response;
        }

        try {
            return $this->buildResponse($pushToken, $response);
        } catch (HttpRequestException $e) {
            return ApnsPushResponse::transportFailure($pushToken, $e->getMessage());
        }
    }

    private function sendRequest(string $pushToken, string $passTypeId, ?ApnsPushOptions $options): ResponseInterface
    {
        $host = $this->sandbox ? self::SANDBOX_HOST : self::PRODUCTION_HOST;
        $url = $host . '/3/device/' . $pushToken;

        $requestOptions = $this->authenticator->getRequestOptions($passTypeId);
        $authHeaders = $requestOptions['headers'] ?? [];
        unset($requestOptions['headers']);

        try {
            return $this->httpClient->request('POST', $url, [
                ...$requestOptions,
                'headers' => [...(\is_array($authHeaders) ? $authHeaders : []), ...$this->buildHeaders($passTypeId, $options)],
                'body' => '{}',
            ]);
        } catch (TransportExceptionInterface $e) {
            throw new HttpRequestException(\sprintf('APNS push request failed for token "%s…": %s', substr($pushToken, 0, 6), $e->getMessage()), $e);
        }
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(string $passTypeId, ?ApnsPushOptions $options): array
    {
        return [
            'apns-topic' => $passTypeId,
            'apns-push-type' => 'background',
            // Apple rejects background pushes sent with the default priority 10.
            'apns-priority' => '5',
            ...($options?->toHeaders() ?? []),
        ];
    }

    private function buildResponse(string $pushToken, ResponseInterface $response): ApnsPushResponse
    {
        try {
            $statusCode = $response->getStatusCode();
            $headers = $response->getHeaders(false);
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new HttpRequestException(\sprintf('APNS push response failed for token "%s…": %s', substr($pushToken, 0, 6), $e->getMessage()), $e);
        }

        $apnsId = $headers['apns-id'][0] ?? null;
        $errorReason = null;
        $unregisteredAt = null;

        if (200 !== $statusCode && '' !== $content) {
            // Error bodies are documented JSON, but proxies may answer HTML etc.
            $decoded = json_decode($content, true);

            if (\is_array($decoded)) {
                if (\array_key_exists('reason', $decoded) && \is_string($decoded['reason'])) {
                    $errorReason = $decoded['reason'];
                }

                if (410 === $statusCode && \array_key_exists('timestamp', $decoded)) {
                    $unregisteredAt = self::parseTimestamp($decoded['timestamp']);
                }
            }
        }

        return new ApnsPushResponse($pushToken, $statusCode, $errorReason, $apnsId, $unregisteredAt);
    }

    /**
     * APNs timestamps are milliseconds since the Unix epoch.
     */
    private static function parseTimestamp(mixed $timestamp): ?\DateTimeImmutable
    {
        if (\is_string($timestamp) && ctype_digit($timestamp)) {
            $timestamp = (int) $timestamp;
        }

        if (!\is_int($timestamp) || $timestamp < 0) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('U.v', \sprintf('%d.%03d', intdiv($timestamp, 1000), $timestamp % 1000));

        return false === $date ? null : $date;
    }
}
