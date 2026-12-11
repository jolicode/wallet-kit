<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\ApplePushProcessor;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApplePushProcessorTest extends TestCase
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

    /**
     * @param array<string, MockResponse>    $responsesByToken keyed by "<apns-topic>|<token>" or, for any topic, by "<token>"
     * @param \ArrayObject<int, string>|null $requestedTokens  collects the token of every APNs request sent
     * @param \ArrayObject<int, string>|null $requestedPushes  collects "<apns-topic>|<token>" for every APNs request sent
     */
    public static function notifier(string $p8KeyPath, array $responsesByToken, ?\ArrayObject $requestedTokens = null, ?\ArrayObject $requestedPushes = null): ApplePushNotifier
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use ($responsesByToken, $requestedTokens, $requestedPushes) {
            $token = substr($url, (int) strrpos($url, '/') + 1);
            $topic = substr($options['normalized_headers']['apns-topic'][0] ?? '', \strlen('apns-topic: '));
            $requestedTokens?->append($token);
            $requestedPushes?->append($topic . '|' . $token);

            return $responsesByToken[$topic . '|' . $token] ?? $responsesByToken[$token];
        });

        $credentials = new AppleCredentials('/dummy/cert.p12', 'dummy', apnsKeyPath: $p8KeyPath, apnsKeyId: 'KEYID123', apnsTeamId: 'TEAMID456');

        return new ApplePushNotifier($httpClient, new AppleApnsJwtProvider($credentials));
    }

    public static function operation(string $pushToken, string $passTypeId = 'pass.com.example'): PendingOperation
    {
        return new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => $pushToken, 'passTypeId' => $passTypeId]);
    }

    public function testRateLimitedTokenDoesNotSinkTheBatch(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'token-1' => new MockResponse('', ['http_code' => 200]),
            'token-2' => new MockResponse('{"reason":"TooManyRequests"}', ['http_code' => 429]),
            'token-3' => new MockResponse('', ['http_code' => 200]),
        ]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$op1, $op2, $op3] = [self::operation('token-1'), self::operation('token-2'), self::operation('token-3')];
        $result = $processor->process([$op1, $op2, $op3]);

        self::assertSame([$op1, $op3], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([$op2], $result->getRateLimited());
    }

    public function testSuccessfulPushesAreRecordedAsSuccesses(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [
            'token-1' => new MockResponse('', ['http_code' => 200]),
            'token-2' => new MockResponse('', ['http_code' => 200]),
        ], $requested);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::never())->method('unregisterInactivePushToken');
        $processor = new ApplePushProcessor($notifier, $repository);

        // Different pass type IDs are pushed in separate groups.
        $op1 = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => 'token-1', 'passTypeId' => 'pass.com.a']);
        $op2 = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => 'token-2', 'passTypeId' => 'pass.com.b']);
        $result = $processor->process([$op1, $op2]);

        self::assertSame([$op1, $op2], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
        self::assertSame(['token-1', 'token-2'], $requested->getArrayCopy());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideIncompletePayloads')]
    public function testOperationWithIncompletePayloadIsRecordedAsFailureWithoutPushing(array $payload): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, ['token-ok' => new MockResponse('', ['http_code' => 200])], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $invalid = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', $payload);
        $valid = self::operation('token-ok');
        $result = $processor->process([$invalid, $valid]);

        self::assertSame([$valid], $result->getSuccesses());
        self::assertSame([], $result->getRateLimited());
        self::assertSame([['operation' => $invalid, 'error' => 'Missing "pushToken" or "passTypeId" in Apple push payload.']], $result->getFailures());
        self::assertSame(['token-ok'], $requested->getArrayCopy());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideIncompletePayloads(): iterable
    {
        yield 'missing pushToken' => [['passTypeId' => 'pass.com.example']];
        yield 'missing passTypeId' => [['pushToken' => 'token-1']];
        yield 'missing both' => [[]];
    }

    public function testDuplicatePushTokensArePushedOncePerPassType(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [
            'token-1' => new MockResponse('', ['http_code' => 200]),
            'token-2' => new MockResponse('', ['http_code' => 200]),
        ], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$first, $duplicate, $other] = [self::operation('token-1'), self::operation('token-1'), self::operation('token-2')];
        $result = $processor->process([$first, $duplicate, $other]);

        self::assertSame(['token-1', 'token-2'], $requested->getArrayCopy());
        // The duplicate shares the outcome of its token's push.
        self::assertSame([$first, $duplicate, $other], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
    }

    public function testInactiveDeviceTokenUnregistersTheRegistration(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'token-gone' => new MockResponse('{"reason":"Unregistered","timestamp":1765400000123}', ['http_code' => 410]),
            'token-ok' => new MockResponse('', ['http_code' => 200]),
        ]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::once())->method('unregisterInactivePushToken')->with(
            'token-gone',
            'pass.com.example',
            self::callback(static fn (\DateTimeImmutable $since): bool => '1765400000.123' === $since->format('U.v')),
        );
        $processor = new ApplePushProcessor($notifier, $repository);

        [$gone, $ok] = [self::operation('token-gone'), self::operation('token-ok')];
        $result = $processor->process([$gone, $ok]);

        // A 410 is a terminal answer: the operation is done, not retried.
        self::assertSame([$gone, $ok], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
    }

    public function testInactiveDeviceTokenWithoutTimestampUnregistersUpToNow(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'token-gone' => new MockResponse('{"reason":"Unregistered"}', ['http_code' => 410]),
        ]);
        $before = new \DateTimeImmutable();
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::once())->method('unregisterInactivePushToken')->with(
            'token-gone',
            'pass.com.example',
            self::callback(static fn (\DateTimeImmutable $since): bool => $since >= $before),
        );
        $processor = new ApplePushProcessor($notifier, $repository);

        $processor->process([self::operation('token-gone')]);
    }

    public function testInactiveDeviceTokenOnlyUnregistersThePassTypeOfThe410(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'pass.com.a|token-1' => new MockResponse('{"reason":"Unregistered","timestamp":1765400000000}', ['http_code' => 410]),
            'pass.com.b|token-1' => new MockResponse('', ['http_code' => 200]),
        ]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::once())->method('unregisterInactivePushToken')->with('token-1', 'pass.com.a', self::isInstanceOf(\DateTimeImmutable::class));
        $processor = new ApplePushProcessor($notifier, $repository);

        [$a, $b] = [self::operation('token-1', 'pass.com.a'), self::operation('token-1', 'pass.com.b')];
        $result = $processor->process([$a, $b]);

        self::assertSame([$a, $b], $result->getSuccesses());
    }

    public function testRejectedPushIsRecordedAsFailureWithReason(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'token-bad' => new MockResponse('{"reason":"BadDeviceToken"}', ['http_code' => 400]),
            'token-ok' => new MockResponse('', ['http_code' => 200]),
        ]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::never())->method('unregisterInactivePushToken');
        $processor = new ApplePushProcessor($notifier, $repository);

        [$bad, $ok] = [self::operation('token-bad'), self::operation('token-ok')];
        $result = $processor->process([$bad, $ok]);

        self::assertSame([$ok], $result->getSuccesses());
        self::assertSame([], $result->getRateLimited());
        self::assertSame([['operation' => $bad, 'error' => 'APNs rejected push (HTTP 400): BadDeviceToken']], $result->getFailures());
    }

    public function testRejectedPushWithoutReasonFallsBackToUnknownReason(): void
    {
        $notifier = self::notifier($this->p8KeyPath, ['token-1' => new MockResponse('', ['http_code' => 500])]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $operation = self::operation('token-1');
        $result = $processor->process([$operation]);

        self::assertSame([['operation' => $operation, 'error' => 'APNs rejected push (HTTP 500): unknown reason']], $result->getFailures());
    }

    public function testSameTokenIsPushedOncePerPassTypeWithItsOwnOutcome(): void
    {
        $pushed = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [
            'pass.com.a|token-1' => new MockResponse('', ['http_code' => 200]),
            'pass.com.b|token-1' => new MockResponse('{"reason":"BadDeviceToken"}', ['http_code' => 400]),
        ], requestedPushes: $pushed);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        // The same device token under two pass types is two APNs topics: two pushes.
        [$a1, $b, $a2] = [self::operation('token-1', 'pass.com.a'), self::operation('token-1', 'pass.com.b'), self::operation('token-1', 'pass.com.a')];
        $result = $processor->process([$a1, $b, $a2]);

        self::assertSame(['pass.com.a|token-1', 'pass.com.b|token-1'], $pushed->getArrayCopy());
        // Each operation gets the outcome of its own topic's push.
        self::assertSame([$a1, $a2], $result->getSuccesses());
        self::assertSame([['operation' => $b, 'error' => 'APNs rejected push (HTTP 400): BadDeviceToken']], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
    }

    public function testQueuedPushOptionsAreSentWithTheirPushes(): void
    {
        $sent = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent) {
            $headers = [];
            foreach (['apns-expiration', 'apns-collapse-id'] as $name) {
                if (\array_key_exists($name, $options['normalized_headers'])) {
                    $headers[$name] = substr($options['normalized_headers'][$name][0], \strlen($name) + 2);
                }
            }
            $sent[] = [substr($url, (int) strrpos($url, '/') + 1), $headers];

            return new MockResponse('', ['http_code' => 200]);
        });
        $credentials = new AppleCredentials('/dummy/cert.p12', 'dummy', apnsKeyPath: $this->p8KeyPath, apnsKeyId: 'KEYID123', apnsTeamId: 'TEAMID456');
        $processor = new ApplePushProcessor(new ApplePushNotifier($httpClient, new AppleApnsJwtProvider($credentials)), $this->createStub(PassRegistrationRepositoryInterface::class));

        $balance = (new ApnsPushOptions(new \DateTimeImmutable('@1765400000'), 'balance'))->toArray();
        $withOptions = static fn (string $token, ?array $options): PendingOperation => new PendingOperation(
            WalletPlatformEnum::APPLE,
            'batch',
            ['pushToken' => $token, 'passTypeId' => 'pass.com.example', ...(null === $options ? [] : ['apnsOptions' => $options])],
        );

        $operations = [
            $withOptions('token-1', $balance),
            $withOptions('token-2', null),
            $withOptions('token-3', ['collapseId' => 'balance', 'expiration' => 1765400000]),
            $withOptions('token-1', ApnsPushOptions::deliverOnce()->toArray()),
        ];
        $result = $processor->process($operations);

        self::assertSame([$operations[0], $operations[2], $operations[1], $operations[3]], $result->getSuccesses(), 'grouped by options');
        self::assertSame([], $result->getFailures());
        usort($sent, static fn (array $a, array $b): int => [$a[0], $a[1]['apns-expiration'] ?? ''] <=> [$b[0], $b[1]['apns-expiration'] ?? '']);
        self::assertSame([
            ['token-1', ['apns-expiration' => '0']],
            ['token-1', ['apns-expiration' => '1765400000', 'apns-collapse-id' => 'balance']],
            ['token-2', []],
            ['token-3', ['apns-expiration' => '1765400000', 'apns-collapse-id' => 'balance']],
        ], $sent, 'same options (whatever the key order) share one batch; a token is pushed once per distinct options');
    }

    public function testInvalidQueuedPushOptionsFailTheOperationWithoutPushing(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, ['token-1' => new MockResponse('', ['http_code' => 200])], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $invalid = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => 'token-2', 'passTypeId' => 'pass.com.example', 'apnsOptions' => ['collapseId' => '']]);
        $valid = self::operation('token-1');
        $result = $processor->process([$invalid, $valid]);

        self::assertSame(['token-1'], $requested->getArrayCopy());
        self::assertSame([$valid], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertSame($invalid, $result->getFailures()[0]['operation']);
        self::assertStringContainsString('Invalid "apnsOptions"', $result->getFailures()[0]['error']);
    }

    public function testNotifierExceptionFailsEveryOperationOfTheGroup(): void
    {
        // No readable APNs key: minting the provider token throws before any push.
        $notifier = self::notifier('/nonexistent/AuthKey.p8', ['token-1' => new MockResponse('', ['http_code' => 200])]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$op1, $dup1, $op2] = [self::operation('token-1'), self::operation('token-1'), self::operation('token-2')];
        $result = $processor->process([$op1, $dup1, $op2]);

        self::assertSame([], $result->getSuccesses());
        self::assertSame([$op1, $dup1, $op2], array_column($result->getFailures(), 'operation'));
        self::assertStringStartsWith('APNs push failed:', $result->getFailures()[0]['error']);
    }
}
