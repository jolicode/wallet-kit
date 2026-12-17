<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\ApnsAuthenticatorInterface;
use Jolicode\WalletKit\Api\Auth\AppleApnsCertificateAuthenticator;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApplePushNotifierTest extends TestCase
{
    private string $p8KeyPath;

    protected function setUp(): void
    {
        $privatePem = TestKeys::ecP256PrivateKeyPem();

        $this->p8KeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_apns_p8_') ?: '';
        file_put_contents($this->p8KeyPath, $privatePem);
    }

    protected function tearDown(): void
    {
        @unlink($this->p8KeyPath);
    }

    private function createNotifier(MockHttpClient $httpClient, bool $sandbox = false): ApplePushNotifier
    {
        $credentials = new AppleCredentials(
            certificatePath: '/dummy/cert.p12',
            certificatePassword: 'dummy',
            apnsKeyPath: $this->p8KeyPath,
            apnsKeyId: 'KEYID123',
            apnsTeamId: 'TEAMID456',
        );
        $jwtProvider = new AppleApnsJwtProvider($credentials);

        return $sandbox
            ? new ApplePushNotifier($httpClient, $jwtProvider, true)
            : new ApplePushNotifier($httpClient, $jwtProvider);
    }

    public function testSendUpdateNotificationSuccessful(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse('', [
                'http_code' => 200,
                'response_headers' => ['apns-id' => 'uuid-123'],
            ]);
        });

        $notifier = $this->createNotifier($httpClient);
        $response = $notifier->sendUpdateNotification('6465766963652d746f6b656e2d61626300000000000000000000000000000000', 'pass.com.example');

        self::assertTrue($response->isSuccessful());
        self::assertSame('6465766963652d746f6b656e2d61626300000000000000000000000000000000', $response->getPushToken());
        self::assertSame('uuid-123', $response->getApnsId());

        self::assertSame('POST', $lastRequest['method']);
        self::assertStringContainsString('/3/device/6465766963652d746f6b656e2d61626300000000000000000000000000000000', $lastRequest['url']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidDeviceTokens(): iterable
    {
        yield 'not hexadecimal' => ['device-token'];
        yield 'too short' => [str_repeat('a', 63)];
        yield 'too long' => [str_repeat('a', 201)];
        yield 'trailing newline' => [str_repeat('a', 64) . "\n"];
        yield 'path traversal' => [str_repeat('a', 64) . '/../../1/x'];
        yield 'query string' => [str_repeat('a', 64) . '?x=1'];
        yield 'empty' => [''];
    }

    #[DataProvider('provideInvalidDeviceTokens')]
    public function testInvalidDeviceTokenIsAnsweredBadDeviceTokenWithoutARequest(string $pushToken): void
    {
        $urls = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse('', ['http_code' => 200]);
        });
        $valid = str_repeat('AbCd0123', 8);

        $responses = $this->createNotifier($httpClient)->sendBatchUpdateNotifications([$pushToken, $valid], 'pass.com.example');

        self::assertSame(['https://api.push.apple.com/3/device/' . $valid], $urls, 'only the valid token is pushed (mixed case hex is valid)');
        self::assertSame($pushToken, $responses[0]->getPushToken());
        self::assertSame(400, $responses[0]->getStatusCode());
        self::assertSame('BadDeviceToken', $responses[0]->getErrorReason());
        self::assertTrue($responses[1]->isSuccessful());

        $single = $this->createNotifier($httpClient)->sendUpdateNotification($pushToken, 'pass.com.example');
        self::assertSame('BadDeviceToken', $single->getErrorReason());
        self::assertCount(1, $urls);
    }

    #[IgnoreDeprecations]
    public function testSandboxIsDeprecatedButStillHonoured(): void
    {
        $this->expectUserDeprecationMessageMatches('/"\$sandbox" argument of ".*ApplePushNotifier" is deprecated/');

        $lastUrl = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastUrl) {
            $lastUrl = $url;

            return new MockResponse('', ['http_code' => 200]);
        });

        $notifier = $this->createNotifier($httpClient, sandbox: true);
        $notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertStringContainsString('api.sandbox.push.apple.com', $lastUrl);
    }

    public function testProductionUsesCorrectHost(): void
    {
        $lastUrl = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastUrl) {
            $lastUrl = $url;

            return new MockResponse('', ['http_code' => 200]);
        });

        $notifier = $this->createNotifier($httpClient);
        $notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertStringContainsString('api.push.apple.com', $lastUrl);
        self::assertStringNotContainsString('sandbox', $lastUrl);
    }

    public function testSendUpdateNotificationHeaders(): void
    {
        $capturedOptions = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$capturedOptions) {
            $capturedOptions = $options;

            return new MockResponse('', ['http_code' => 200]);
        });

        $notifier = $this->createNotifier($httpClient);
        $notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example.loyalty');

        self::assertNotNull($capturedOptions);
        $headers = $capturedOptions['headers'] ?? [];
        $headerMap = [];
        foreach ($headers as $header) {
            if (\is_string($header)) {
                [$name, $value] = explode(':', $header, 2);
                $headerMap[strtolower(trim($name))] = trim($value);
            }
        }

        self::assertStringStartsWith('bearer ', $headerMap['authorization'] ?? '');
        self::assertSame('pass.com.example.loyalty', $headerMap['apns-topic'] ?? '');
        self::assertSame('background', $headerMap['apns-push-type'] ?? '');
    }

    public function testSendUpdateNotification410Gone(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"reason":"Unregistered"}', [
            'http_code' => 410,
        ]));

        $notifier = $this->createNotifier($httpClient);
        $response = $notifier->sendUpdateNotification('657870697265642d746f6b656e00000000000000000000000000000000000000', 'pass.com.example');

        self::assertTrue($response->isDeviceTokenInactive());
        self::assertSame('Unregistered', $response->getErrorReason());
        self::assertNull($response->getUnregisteredAt(), 'no timestamp in the body');
    }

    #[DataProvider('provide410Timestamps')]
    public function testSendUpdateNotification410ParsesTheTimestamp(string $body, ?string $expected): void
    {
        $httpClient = new MockHttpClient(new MockResponse($body, ['http_code' => 410]));

        $response = $this->createNotifier($httpClient)->sendUpdateNotification('657870697265642d746f6b656e00000000000000000000000000000000000000', 'pass.com.example');

        self::assertSame($expected, $response->getUnregisteredAt()?->format('U.v'));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provide410Timestamps(): iterable
    {
        yield 'milliseconds' => ['{"reason":"Unregistered","timestamp":1765400000123}', '1765400000.123'];
        yield 'numeric string' => ['{"reason":"Unregistered","timestamp":"1765400000007"}', '1765400000.007'];
        yield 'not numeric' => ['{"reason":"Unregistered","timestamp":"yesterday"}', null];
    }

    public function testTimestampIsIgnoredOutsideA410(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"reason":"BadDeviceToken","timestamp":1765400000000}', ['http_code' => 400]));

        $response = $this->createNotifier($httpClient)->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertNull($response->getUnregisteredAt());
    }

    public function testSendUpdateNotification429RateLimited(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"reason":"TooManyRequests"}', [
            'http_code' => 429,
        ]));

        $notifier = $this->createNotifier($httpClient);
        $response = $notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertTrue($response->isRateLimited());
    }

    public function testSendBatchUpdateNotifications(): void
    {
        $requestCount = 0;
        $httpClient = new MockHttpClient(function () use (&$requestCount) {
            ++$requestCount;

            return new MockResponse('', [
                'http_code' => 200,
                'response_headers' => ['apns-id' => 'batch-' . $requestCount],
            ]);
        });

        $notifier = $this->createNotifier($httpClient);
        $responses = $notifier->sendBatchUpdateNotifications(
            ['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000', '746f6b656e2d3300000000000000000000000000000000000000000000000000'],
            'pass.com.example',
        );

        self::assertCount(3, $responses);
        self::assertSame(3, $requestCount);

        foreach ($responses as $response) {
            self::assertTrue($response->isSuccessful());
        }
    }

    public function testSendBatchEmptyTokensReturnsEmpty(): void
    {
        $httpClient = new MockHttpClient([]);
        $notifier = $this->createNotifier($httpClient);

        $responses = $notifier->sendBatchUpdateNotifications([], 'pass.com.example');

        self::assertSame([], $responses);
    }

    public function testSendBatchMixedResponses(): void
    {
        $callIndex = 0;
        $httpClient = new MockHttpClient(function () use (&$callIndex) {
            ++$callIndex;

            return match ($callIndex) {
                1 => new MockResponse('', ['http_code' => 200]),
                2 => new MockResponse('{"reason":"Unregistered"}', ['http_code' => 410]),
                default => new MockResponse('', ['http_code' => 200]),
            };
        });

        $notifier = $this->createNotifier($httpClient);
        $responses = $notifier->sendBatchUpdateNotifications(
            ['746f6b656e2d6f6b000000000000000000000000000000000000000000000000', '746f6b656e2d676f6e6500000000000000000000000000000000000000000000', '746f6b656e2d6f6b320000000000000000000000000000000000000000000000'],
            'pass.com.example',
        );

        self::assertCount(3, $responses);

        $inactive = array_filter($responses, fn ($r) => $r->isDeviceTokenInactive());
        self::assertCount(1, $inactive);
    }

    public function testBatchTransportErrorOnOneTokenDoesNotAbortBatch(): void
    {
        $httpClient = new MockHttpClient(static function ($method, $url) {
            if (str_ends_with($url, '/746f6b656e2d3200000000000000000000000000000000000000000000000000')) {
                return new MockResponse('', ['error' => 'connection reset']);
            }

            return new MockResponse('', ['http_code' => 200]);
        });

        $responses = $this->createNotifier($httpClient)->sendBatchUpdateNotifications(['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000', '746f6b656e2d3300000000000000000000000000000000000000000000000000'], 'pass.com.example');

        self::assertCount(3, $responses);
        self::assertSame(['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000', '746f6b656e2d3300000000000000000000000000000000000000000000000000'], array_map(static fn ($r) => $r->getPushToken(), $responses));
        self::assertTrue($responses[0]->isSuccessful());
        self::assertTrue($responses[1]->isFailed());
        self::assertSame(0, $responses[1]->getStatusCode());
        self::assertStringContainsString('connection reset', (string) $responses[1]->getErrorReason());
        self::assertTrue($responses[2]->isSuccessful());
    }

    public function testBatchEagerRequestFailureOnOneTokenDoesNotAbortBatch(): void
    {
        $httpClient = new MockHttpClient(static function ($method, $url) {
            if (str_ends_with($url, '/746f6b656e2d3200000000000000000000000000000000000000000000000000')) {
                throw new \Symfony\Component\HttpClient\Exception\TransportException('DNS failure');
            }

            return new MockResponse('', ['http_code' => 200]);
        });

        $responses = $this->createNotifier($httpClient)->sendBatchUpdateNotifications(['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000', '746f6b656e2d3300000000000000000000000000000000000000000000000000'], 'pass.com.example');

        self::assertCount(3, $responses);
        self::assertTrue($responses[0]->isSuccessful());
        self::assertSame(0, $responses[1]->getStatusCode());
        self::assertStringContainsString('DNS failure', (string) $responses[1]->getErrorReason());
        self::assertTrue($responses[2]->isSuccessful());
    }

    public function testTransportErrorDuringExpiredTokenRetryIsReportedPerToken(): void
    {
        $calls = 0;
        $httpClient = new MockHttpClient(static function () use (&$calls) {
            ++$calls;

            if (1 === $calls) {
                return new MockResponse('{"reason":"ExpiredProviderToken"}', ['http_code' => 403]);
            }

            return new MockResponse('', ['error' => 'connection reset']);
        });

        $response = $this->createNotifier($httpClient)->sendUpdateNotification('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertSame(2, $calls);
        self::assertSame(0, $response->getStatusCode());
        self::assertTrue($response->isFailed());
    }

    public function testPushOptionsAddExpirationAndCollapseIdHeaders(): void
    {
        $captured = [];
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$captured) {
            $captured[] = self::headerMap($options);

            return new MockResponse('', ['http_code' => 200]);
        });

        $notifier = $this->createNotifier($httpClient);
        $notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example', new ApnsPushOptions(new \DateTimeImmutable('@1765400000'), 'loyalty-balance'));
        $notifier->sendBatchUpdateNotifications(['746f6b656e2d3200000000000000000000000000000000000000000000000000'], 'pass.com.example', ApnsPushOptions::deliverOnce());
        $notifier->sendUpdateNotification('746f6b656e2d3300000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertSame('1765400000', $captured[0]['apns-expiration'] ?? null);
        self::assertSame('loyalty-balance', $captured[0]['apns-collapse-id'] ?? null);
        self::assertSame('0', $captured[1]['apns-expiration'] ?? null, 'deliver once');
        self::assertArrayNotHasKey('apns-collapse-id', $captured[1]);
        self::assertArrayNotHasKey('apns-expiration', $captured[2]);
        self::assertArrayNotHasKey('apns-collapse-id', $captured[2]);
    }

    public function testCollapseIdLongerThan64BytesIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ApnsPushOptions(collapseId: str_repeat('é', 33));
    }

    public function testCertificateModeUsesMutualTlsWithoutAuthorizationHeader(): void
    {
        [$p12Path, $otherP12Path] = [self::createP12('pass.com.example', 'secret'), self::createP12('pass.com.other', 'other')];

        try {
            $authenticator = new AppleApnsCertificateAuthenticator(
                new AppleCredentials(certificatePath: $p12Path, certificatePassword: 'secret', passTypeIdentifier: 'pass.com.example'),
                ['pass.com.other' => new AppleCredentials(certificatePath: $otherP12Path, certificatePassword: 'other', passTypeIdentifier: 'pass.com.other')],
            );

            $captured = [];
            $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$captured) {
                $captured[] = $options;

                return new MockResponse('', ['http_code' => 200]);
            });

            $notifier = new ApplePushNotifier($httpClient, $authenticator);
            self::assertTrue($notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example')->isSuccessful());
            $notifier->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.other');

            [$first, $second] = $captured;
            self::assertArrayNotHasKey('authorization', self::headerMap($first));
            self::assertSame('pass.com.example', self::headerMap($first)['apns-topic'] ?? null);

            // One TLS identity per APNs topic, written as files the HTTP client can load.
            self::assertNotSame($first['local_cert'], $second['local_cert']);
            self::assertStringContainsString('-----BEGIN CERTIFICATE-----', (string) file_get_contents($first['local_cert']));
            self::assertSame(0600, fileperms($first['local_pk']) & 0777);

            // The private key on disk is encrypted with the passphrase handed to the client.
            $key = (string) file_get_contents($first['local_pk']);
            self::assertStringContainsString('ENCRYPTED', $key);
            self::assertNotFalse(openssl_pkey_get_private($key, $first['passphrase']));
            self::assertSame(
                openssl_x509_fingerprint((string) file_get_contents($first['local_cert'])),
                openssl_x509_fingerprint(self::readP12($p12Path, 'secret')['cert']),
            );

            $files = [$first['local_cert'], $first['local_pk'], $second['local_cert'], $second['local_pk']];
            unset($notifier, $authenticator);
            gc_collect_cycles();

            foreach ($files as $file) {
                self::assertFileDoesNotExist($file, 'temporary identity files are deleted with the authenticator');
            }
        } finally {
            @unlink($p12Path);
            @unlink($otherP12Path);
        }
    }

    public function testCertificateModeUsesTheDedicatedApnsCertificate(): void
    {
        $signingP12 = self::createP12('pass.com.example', 'sign');
        $apnsP12 = self::createP12('pass.com.example', 'push');

        try {
            $authenticator = new AppleApnsCertificateAuthenticator(new AppleCredentials(
                certificatePath: $signingP12,
                certificatePassword: 'sign',
                apnsCertificatePath: $apnsP12,
                apnsCertificatePassword: 'push',
            ));

            $options = $authenticator->getRequestOptions('pass.com.example');

            self::assertSame(
                openssl_x509_fingerprint(self::readP12($apnsP12, 'push')['cert']),
                openssl_x509_fingerprint((string) file_get_contents($options['local_cert'])),
            );
        } finally {
            @unlink($signingP12);
            @unlink($apnsP12);
        }
    }

    public function testCertificateModeExplainsAWrongPassword(): void
    {
        $p12Path = self::createP12('pass.com.example', 'secret');

        try {
            $authenticator = new AppleApnsCertificateAuthenticator(new AppleCredentials(certificatePath: $p12Path, certificatePassword: 'nope'));

            $this->expectException(\Jolicode\WalletKit\Exception\Api\AuthenticationException::class);
            $this->expectExceptionMessage('wrong password');

            $authenticator->getRequestOptions('pass.com.example');
        } finally {
            @unlink($p12Path);
        }
    }

    public function testExpiredProviderTokenIsNotRetriedWhenTheAuthenticatorCannotRefresh(): void
    {
        $requests = 0;
        $httpClient = new MockHttpClient(function () use (&$requests) {
            ++$requests;

            return new MockResponse('{"reason":"ExpiredProviderToken"}', ['http_code' => 403]);
        });

        $authenticator = new class implements ApnsAuthenticatorInterface {
            public function getRequestOptions(string $passTypeId): array
            {
                return [];
            }

            public function onExpiredProviderToken(): bool
            {
                return false;
            }
        };

        $response = (new ApplePushNotifier($httpClient, $authenticator))->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(1, $requests, 'certificate mode has no token to refresh: no retry');
    }

    public function testExpiredJwtIsRetriedOnce(): void
    {
        $requests = 0;
        $httpClient = new MockHttpClient(function () use (&$requests) {
            ++$requests;

            return 1 === $requests
                ? new MockResponse('{"reason":"ExpiredProviderToken"}', ['http_code' => 403])
                : new MockResponse('', ['http_code' => 200]);
        });

        $response = $this->createNotifier($httpClient)->sendUpdateNotification('746f6b656e000000000000000000000000000000000000000000000000000000', 'pass.com.example');

        self::assertTrue($response->isSuccessful());
        self::assertSame(2, $requests);
    }

    public function testExpiredProviderTokenIsRefreshedOncePerBatchAndRetriesRunConcurrently(): void
    {
        $log = [];
        $attempts = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url) use (&$log, &$attempts) {
            $token = substr($url, strrpos($url, '/') + 1);
            $attempts[$token] = ($attempts[$token] ?? 0) + 1;

            if (1 === $attempts[$token]) {
                return new MockResponse('{"reason":"ExpiredProviderToken"}', ['http_code' => 403]);
            }

            $log[] = 'send:' . $token;

            // The body is produced only when the response is read.
            $body = (static function () use (&$log, $token): \Generator {
                $log[] = 'read:' . $token;

                yield '{}';
            })();

            return new MockResponse($body, ['http_code' => 200, 'response_headers' => ['apns-id' => 'retry-' . $token]]);
        });

        $authenticator = new class implements ApnsAuthenticatorInterface {
            public int $refreshes = 0;

            public function getRequestOptions(string $passTypeId): array
            {
                return [];
            }

            public function onExpiredProviderToken(): bool
            {
                ++$this->refreshes;

                return true;
            }
        };

        $tokens = ['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000', '746f6b656e2d3300000000000000000000000000000000000000000000000000', '746f6b656e2d3400000000000000000000000000000000000000000000000000', '746f6b656e2d3500000000000000000000000000000000000000000000000000'];
        $responses = (new ApplePushNotifier($httpClient, $authenticator))->sendBatchUpdateNotifications($tokens, 'pass.com.example');

        self::assertSame(1, $authenticator->refreshes, 'the provider token is refreshed once per batch');
        self::assertSame(10, array_sum($attempts));
        self::assertSame(['send:746f6b656e2d3100000000000000000000000000000000000000000000000000', 'send:746f6b656e2d3200000000000000000000000000000000000000000000000000', 'send:746f6b656e2d3300000000000000000000000000000000000000000000000000', 'send:746f6b656e2d3400000000000000000000000000000000000000000000000000', 'send:746f6b656e2d3500000000000000000000000000000000000000000000000000'], \array_slice($log, 0, 5), 'every retry is fired before any is read');
        self::assertCount(5, $responses);

        foreach ($tokens as $i => $token) {
            self::assertSame($token, $responses[$i]->getPushToken());
            self::assertTrue($responses[$i]->isSuccessful());
            self::assertSame('retry-' . $token, $responses[$i]->getApnsId());
        }
    }

    public function testOnlyExpiredTokensAreRetriedInABatch(): void
    {
        $attempts = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url) use (&$attempts) {
            $token = substr($url, strrpos($url, '/') + 1);
            $attempts[$token] = ($attempts[$token] ?? 0) + 1;

            return match (true) {
                '746f6b656e2d3200000000000000000000000000000000000000000000000000' === $token && 1 === $attempts[$token] => new MockResponse('{"reason":"ExpiredProviderToken"}', ['http_code' => 403]),
                '746f6b656e2d3300000000000000000000000000000000000000000000000000' === $token => new MockResponse('{"reason":"BadDeviceToken"}', ['http_code' => 400]),
                default => new MockResponse('', ['http_code' => 200]),
            };
        });

        $responses = $this->createNotifier($httpClient)->sendBatchUpdateNotifications(['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000', '746f6b656e2d3300000000000000000000000000000000000000000000000000'], 'pass.com.example');

        self::assertSame(['746f6b656e2d3100000000000000000000000000000000000000000000000000' => 1, '746f6b656e2d3200000000000000000000000000000000000000000000000000' => 2, '746f6b656e2d3300000000000000000000000000000000000000000000000000' => 1], $attempts);
        self::assertTrue($responses[0]->isSuccessful());
        self::assertTrue($responses[1]->isSuccessful());
        self::assertSame(400, $responses[2]->getStatusCode());
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, string>
     */
    private static function headerMap(array $options): array
    {
        $map = [];
        foreach ($options['headers'] ?? [] as $header) {
            if (\is_string($header)) {
                [$name, $value] = explode(':', $header, 2);
                $map[strtolower(trim($name))] = trim($value);
            }
        }

        return $map;
    }

    private static function createP12(string $passTypeId, string $password): string
    {
        // EC keys: fast to generate, and enough for the identity plumbing under test.
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['CN' => 'Pass Type ID: ' . $passTypeId], $key, ['digest_alg' => 'sha256']);
        self::assertNotFalse($csr);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        self::assertNotFalse($cert);

        $path = tempnam(sys_get_temp_dir(), 'wallet_kit_apns_p12_') ?: '';
        openssl_pkcs12_export_to_file($cert, $path, $key, $password);

        return $path;
    }

    /**
     * @return array{cert: string, pkey: string}
     */
    private static function readP12(string $path, string $password): array
    {
        $certs = [];
        self::assertTrue(openssl_pkcs12_read((string) file_get_contents($path), $certs, $password));

        return $certs;
    }
}
