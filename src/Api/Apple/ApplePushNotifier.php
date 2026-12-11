<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Exception\Api\HttpRequestException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class ApplePushNotifier
{
    private const PRODUCTION_HOST = 'https://api.push.apple.com';
    private const SANDBOX_HOST = 'https://api.sandbox.push.apple.com';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly AppleApnsJwtProvider $jwtProvider,
        private readonly bool $sandbox = false,
    ) {
    }

    /**
     * Transport failures (DNS, connection reset, timeout…) are reported as an
     * ApnsPushResponse with status 0 (see ApnsPushResponse::transportFailure()),
     * never thrown.
     */
    public function sendUpdateNotification(string $pushToken, string $passTypeId): ApnsPushResponse
    {
        return $this->readResponse($pushToken, $passTypeId, $this->trySendRequest($pushToken, $passTypeId));
    }

    /**
     * @param string[] $pushTokens
     *
     * @return ApnsPushResponse[] one response per input token, input order preserved
     */
    public function sendBatchUpdateNotifications(array $pushTokens, string $passTypeId): array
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
            $responses[] = $this->trySendRequest($pushToken, $passTypeId);
        }

        $results = [];
        foreach (array_values($pushTokens) as $i => $pushToken) {
            $results[] = $this->readResponse($pushToken, $passTypeId, $responses[$i]);
        }

        return $results;
    }

    /**
     * Reads the response and transparently handles the one recoverable APNs
     * failure: an expired provider token — the JWT is re-minted, then the
     * push is retried once.
     */
    private function readResponse(string $pushToken, string $passTypeId, ResponseInterface|ApnsPushResponse $response): ApnsPushResponse
    {
        $result = $this->tryBuildResponse($pushToken, $response);

        if (403 === $result->getStatusCode() && 'ExpiredProviderToken' === $result->getErrorReason()) {
            $this->jwtProvider->invalidate();

            $retry = $this->tryBuildResponse($pushToken, $this->trySendRequest($pushToken, $passTypeId));

            if (!($retry->isFailed() && 'ExpiredProviderToken' === $retry->getErrorReason())) {
                return $retry;
            }
        }

        return $result;
    }

    private function trySendRequest(string $pushToken, string $passTypeId): ResponseInterface|ApnsPushResponse
    {
        try {
            return $this->sendRequest($pushToken, $passTypeId);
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

    private function sendRequest(string $pushToken, string $passTypeId): ResponseInterface
    {
        $host = $this->sandbox ? self::SANDBOX_HOST : self::PRODUCTION_HOST;
        $url = $host . '/3/device/' . $pushToken;

        try {
            return $this->httpClient->request('POST', $url, [
                'headers' => $this->buildHeaders($passTypeId),
                'body' => '{}',
            ]);
        } catch (TransportExceptionInterface $e) {
            throw new HttpRequestException(\sprintf('APNS push request failed for token "%s…": %s', substr($pushToken, 0, 6), $e->getMessage()), $e);
        }
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(string $passTypeId): array
    {
        $jwt = $this->jwtProvider->getToken()->getAccessToken();

        return [
            'authorization' => 'bearer ' . $jwt,
            'apns-topic' => $passTypeId,
            'apns-push-type' => 'background',
            // Apple rejects background pushes sent with the default priority 10.
            'apns-priority' => '5',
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
