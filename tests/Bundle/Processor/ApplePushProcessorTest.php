<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\ApplePushProcessor;
use Jolicode\WalletKit\Bundle\Repository\DisabledRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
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
            '746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
            '746f6b656e2d3200000000000000000000000000000000000000000000000000' => new MockResponse('{"reason":"TooManyRequests"}', ['http_code' => 429]),
            '746f6b656e2d3300000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
        ]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$op1, $op2, $op3] = [self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d3200000000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d3300000000000000000000000000000000000000000000000000')];
        $result = $processor->process([$op1, $op2, $op3]);

        self::assertSame([$op1, $op3], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([$op2], $result->getRateLimited());
    }

    public function testSuccessfulPushesAreRecordedAsSuccesses(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [
            '746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
            '746f6b656e2d3200000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
        ], $requested);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::never())->method('unregisterInactivePushToken');
        $processor = new ApplePushProcessor($notifier, $repository);

        // Different pass type IDs are pushed in separate groups.
        $op1 = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => '746f6b656e2d3100000000000000000000000000000000000000000000000000', 'passTypeId' => 'pass.com.a']);
        $op2 = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => '746f6b656e2d3200000000000000000000000000000000000000000000000000', 'passTypeId' => 'pass.com.b']);
        $result = $processor->process([$op1, $op2]);

        self::assertSame([$op1, $op2], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
        self::assertSame(['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000'], $requested->getArrayCopy());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideIncompletePayloads')]
    public function testOperationWithIncompletePayloadIsRecordedAsFailureWithoutPushing(array $payload): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, ['746f6b656e2d6f6b000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200])], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $invalid = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', $payload);
        $valid = self::operation('746f6b656e2d6f6b000000000000000000000000000000000000000000000000');
        $result = $processor->process([$invalid, $valid]);

        self::assertSame([$valid], $result->getSuccesses());
        self::assertSame([], $result->getRateLimited());
        self::assertSame([['operation' => $invalid, 'error' => 'Missing "pushToken" or "passTypeId" in Apple push payload.']], $result->getFailures());
        self::assertSame(['746f6b656e2d6f6b000000000000000000000000000000000000000000000000'], $requested->getArrayCopy());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideIncompletePayloads(): iterable
    {
        yield 'missing pushToken' => [['passTypeId' => 'pass.com.example']];
        yield 'missing passTypeId' => [['pushToken' => '746f6b656e2d3100000000000000000000000000000000000000000000000000']];
        yield 'missing both' => [[]];
    }

    public function testDuplicatePushTokensArePushedOncePerPassType(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [
            '746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
            '746f6b656e2d3200000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
        ], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$first, $duplicate, $other] = [self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d3200000000000000000000000000000000000000000000000000')];
        $result = $processor->process([$first, $duplicate, $other]);

        self::assertSame(['746f6b656e2d3100000000000000000000000000000000000000000000000000', '746f6b656e2d3200000000000000000000000000000000000000000000000000'], $requested->getArrayCopy());
        // The duplicate shares the outcome of its token's push.
        self::assertSame([$first, $duplicate, $other], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
    }

    public function testInactiveDeviceTokenUnregistersTheRegistration(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            '746f6b656e2d676f6e6500000000000000000000000000000000000000000000' => new MockResponse('{"reason":"Unregistered","timestamp":1765400000123}', ['http_code' => 410]),
            '746f6b656e2d6f6b000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
        ]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::once())->method('unregisterInactivePushToken')->with(
            '746f6b656e2d676f6e6500000000000000000000000000000000000000000000',
            'pass.com.example',
            self::callback(static fn (\DateTimeImmutable $since): bool => '1765400000.123' === $since->format('U.v')),
        );
        $processor = new ApplePushProcessor($notifier, $repository);

        [$gone, $ok] = [self::operation('746f6b656e2d676f6e6500000000000000000000000000000000000000000000'), self::operation('746f6b656e2d6f6b000000000000000000000000000000000000000000000000')];
        $result = $processor->process([$gone, $ok]);

        // A 410 is a terminal answer: the operation is done, not retried.
        self::assertSame([$gone, $ok], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([], $result->getRateLimited());
    }

    public function testInactiveDeviceTokenWithoutTimestampUnregistersUpToNow(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            '746f6b656e2d676f6e6500000000000000000000000000000000000000000000' => new MockResponse('{"reason":"Unregistered"}', ['http_code' => 410]),
        ]);
        $before = new \DateTimeImmutable();
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::once())->method('unregisterInactivePushToken')->with(
            '746f6b656e2d676f6e6500000000000000000000000000000000000000000000',
            'pass.com.example',
            self::callback(static fn (\DateTimeImmutable $since): bool => $since >= $before),
        );
        $processor = new ApplePushProcessor($notifier, $repository);

        $processor->process([self::operation('746f6b656e2d676f6e6500000000000000000000000000000000000000000000')]);
    }

    public function testInactiveDeviceTokenOnlyUnregistersThePassTypeOfThe410(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'pass.com.a|746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('{"reason":"Unregistered","timestamp":1765400000000}', ['http_code' => 410]),
            'pass.com.b|746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
        ]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::once())->method('unregisterInactivePushToken')->with('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.a', self::isInstanceOf(\DateTimeImmutable::class));
        $processor = new ApplePushProcessor($notifier, $repository);

        [$a, $b] = [self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.a'), self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.b')];
        $result = $processor->process([$a, $b]);

        self::assertSame([$a, $b], $result->getSuccesses());
    }

    public function testRejectedPushIsRecordedAsFailureWithReason(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            '746f6b656e2d6261640000000000000000000000000000000000000000000000' => new MockResponse('{"reason":"MissingTopic"}', ['http_code' => 400]),
            '746f6b656e2d6f6b000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
        ]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::never())->method('unregisterInactivePushToken');
        $processor = new ApplePushProcessor($notifier, $repository);

        [$bad, $ok] = [self::operation('746f6b656e2d6261640000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d6f6b000000000000000000000000000000000000000000000000')];
        $result = $processor->process([$bad, $ok]);

        self::assertSame([$ok], $result->getSuccesses());
        self::assertSame([], $result->getRateLimited());
        self::assertSame([['operation' => $bad, 'error' => 'APNs rejected push (HTTP 400): MissingTopic']], $result->getFailures());
        self::assertFalse($result->isPermanentFailure($bad));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePermanentTokenRejections(): iterable
    {
        yield 'BadDeviceToken' => ['BadDeviceToken'];
        yield 'DeviceTokenNotForTopic' => ['DeviceTokenNotForTopic'];
    }

    #[DataProvider('providePermanentTokenRejections')]
    public function testTokenRejectedForGoodFailsPermanentlyAndDisablesTheRegistration(string $reason): void
    {
        $bad = str_repeat('b', 64);
        $notifier = self::notifier($this->p8KeyPath, [
            $bad => new MockResponse(json_encode(['reason' => $reason], \JSON_THROW_ON_ERROR), ['http_code' => 400]),
            str_repeat('c', 64) => new MockResponse('', ['http_code' => 200]),
        ]);
        /** @var PassRegistrationRepositoryInterface&DisabledRegistrationRepositoryInterface&MockObject $repository */
        $repository = $this->createMockForIntersectionOfInterfaces([PassRegistrationRepositoryInterface::class, DisabledRegistrationRepositoryInterface::class]);
        $repository->expects(self::once())->method('disablePushToken')->with($bad, 'pass.com.example', $reason);
        $repository->expects(self::never())->method('unregisterInactivePushToken');
        $processor = new ApplePushProcessor($notifier, $repository);

        [$failed, $duplicate, $ok] = [self::operation($bad), self::operation($bad), self::operation(str_repeat('c', 64))];
        $result = $processor->process([$failed, $duplicate, $ok]);

        self::assertSame([$ok], $result->getSuccesses());
        self::assertSame([$failed, $duplicate], array_column($result->getFailures(), 'operation'));
        self::assertSame('APNs rejected push (HTTP 400): ' . $reason, $result->getFailures()[0]['error']);
        self::assertTrue($result->isPermanentFailure($failed), 'retrying can never help');
        self::assertTrue($result->isPermanentFailure($duplicate));
    }

    public function testTokenRejectedForGoodKeepsTheRegistrationsOfARepositoryThatCannotDisable(): void
    {
        $bad = str_repeat('b', 64);
        $notifier = self::notifier($this->p8KeyPath, [$bad => new MockResponse(json_encode(['reason' => 'DeviceTokenNotForTopic'], \JSON_THROW_ON_ERROR), ['http_code' => 400])]);
        $repository = $this->createMock(PassRegistrationRepositoryInterface::class);
        $repository->expects(self::never())->method('unregisterInactivePushToken');

        $operation = self::operation($bad);
        $result = (new ApplePushProcessor($notifier, $repository))->process([$operation]);

        self::assertTrue($result->isPermanentFailure($operation));
    }

    public function testMalformedQueuedTokenFailsPermanentlyWithoutAPush(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $operation = self::operation('not-a-token');
        $result = $processor->process([$operation]);

        self::assertSame([], $requested->getArrayCopy());
        self::assertTrue($result->isPermanentFailure($operation));
    }

    public function testRejectedPushWithoutReasonFallsBackToUnknownReason(): void
    {
        $notifier = self::notifier($this->p8KeyPath, ['746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 500])]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $operation = self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000');
        $result = $processor->process([$operation]);

        self::assertSame([['operation' => $operation, 'error' => 'APNs rejected push (HTTP 500): unknown reason']], $result->getFailures());
    }

    public function testSameTokenIsPushedOncePerPassTypeWithItsOwnOutcome(): void
    {
        $pushed = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, [
            'pass.com.a|746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200]),
            'pass.com.b|746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('{"reason":"BadDeviceToken"}', ['http_code' => 400]),
        ], requestedPushes: $pushed);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        // The same device token under two pass types is two APNs topics: two pushes.
        [$a1, $b, $a2] = [self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.a'), self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.b'), self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.a')];
        $result = $processor->process([$a1, $b, $a2]);

        self::assertSame(['pass.com.a|746f6b656e2d3100000000000000000000000000000000000000000000000000', 'pass.com.b|746f6b656e2d3100000000000000000000000000000000000000000000000000'], $pushed->getArrayCopy());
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
            $withOptions('746f6b656e2d3100000000000000000000000000000000000000000000000000', $balance),
            $withOptions('746f6b656e2d3200000000000000000000000000000000000000000000000000', null),
            $withOptions('746f6b656e2d3300000000000000000000000000000000000000000000000000', ['collapseId' => 'balance', 'expiration' => 1765400000]),
            $withOptions('746f6b656e2d3100000000000000000000000000000000000000000000000000', ApnsPushOptions::deliverOnce()->toArray()),
        ];
        $result = $processor->process($operations);

        self::assertSame([$operations[0], $operations[2], $operations[1], $operations[3]], $result->getSuccesses(), 'grouped by options');
        self::assertSame([], $result->getFailures());
        usort($sent, static fn (array $a, array $b): int => [$a[0], $a[1]['apns-expiration'] ?? ''] <=> [$b[0], $b[1]['apns-expiration'] ?? '']);
        self::assertSame([
            ['746f6b656e2d3100000000000000000000000000000000000000000000000000', ['apns-expiration' => '0']],
            ['746f6b656e2d3100000000000000000000000000000000000000000000000000', ['apns-expiration' => '1765400000', 'apns-collapse-id' => 'balance']],
            ['746f6b656e2d3200000000000000000000000000000000000000000000000000', []],
            ['746f6b656e2d3300000000000000000000000000000000000000000000000000', ['apns-expiration' => '1765400000', 'apns-collapse-id' => 'balance']],
        ], $sent, 'same options (whatever the key order) share one batch; a token is pushed once per distinct options');
    }

    public function testInvalidQueuedPushOptionsFailTheOperationWithoutPushing(): void
    {
        $requested = new \ArrayObject();
        $notifier = self::notifier($this->p8KeyPath, ['746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200])], $requested);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        $invalid = new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => '746f6b656e2d3200000000000000000000000000000000000000000000000000', 'passTypeId' => 'pass.com.example', 'apnsOptions' => ['collapseId' => '']]);
        $valid = self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000');
        $result = $processor->process([$invalid, $valid]);

        self::assertSame(['746f6b656e2d3100000000000000000000000000000000000000000000000000'], $requested->getArrayCopy());
        self::assertSame([$valid], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertSame($invalid, $result->getFailures()[0]['operation']);
        self::assertStringContainsString('Invalid "apnsOptions"', $result->getFailures()[0]['error']);
    }

    public function testNotifierExceptionFailsEveryOperationOfTheGroup(): void
    {
        // No readable APNs key: minting the provider token throws before any push.
        $notifier = self::notifier('/nonexistent/AuthKey.p8', ['746f6b656e2d3100000000000000000000000000000000000000000000000000' => new MockResponse('', ['http_code' => 200])]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$op1, $dup1, $op2] = [self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d3100000000000000000000000000000000000000000000000000'), self::operation('746f6b656e2d3200000000000000000000000000000000000000000000000000')];
        $result = $processor->process([$op1, $dup1, $op2]);

        self::assertSame([], $result->getSuccesses());
        self::assertSame([$op1, $dup1, $op2], array_column($result->getFailures(), 'operation'));
        self::assertStringStartsWith('APNs push failed:', $result->getFailures()[0]['error']);
    }
}
