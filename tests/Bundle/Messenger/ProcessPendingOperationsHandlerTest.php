<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Messenger;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsHandler;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Processor\PendingOperationProcessorInterface;
use Jolicode\WalletKit\Bundle\Processor\ProcessResult;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\PermanentOperationFailureException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final class ProcessPendingOperationsHandlerTest extends TestCase
{
    private InMemoryPendingOperationRepository $repository;

    /** @var list<Envelope> */
    private array $dispatched = [];

    protected function setUp(): void
    {
        $this->repository = new InMemoryPendingOperationRepository();
        $this->dispatched = [];
    }

    /**
     * @param array<string, array<string, int>>|null $batchConfig
     */
    private function handler(PendingOperationProcessorInterface $processor, int $interval = 7, ?array $batchConfig = null): ProcessPendingOperationsHandler
    {
        return new ProcessPendingOperationsHandler(
            $this->repository,
            $this->bus(),
            new ServiceLocator([$processor->supports()->value => static fn (): PendingOperationProcessorInterface => $processor]),
            $batchConfig ?? ['apple' => ['pushBatchSize' => 50, 'pushBatchInterval' => $interval]],
        );
    }

    private function bus(): MessageBusInterface
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message, array $stamps = []): Envelope {
            $envelope = Envelope::wrap($message, $stamps);
            $this->dispatched[] = $envelope;

            return $envelope;
        });

        return $bus;
    }

    private static function processor(\Closure $process, WalletPlatformEnum $platform = WalletPlatformEnum::APPLE): PendingOperationProcessorInterface
    {
        return new class($process, $platform) implements PendingOperationProcessorInterface {
            public function __construct(private readonly \Closure $process, private readonly WalletPlatformEnum $platform)
            {
            }

            public function supports(): WalletPlatformEnum
            {
                return $this->platform;
            }

            public function process(array $operations): ProcessResult
            {
                return ($this->process)($operations);
            }
        };
    }

    private static function operation(string $token): PendingOperation
    {
        return new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => $token, 'passTypeId' => 'pass.x']);
    }

    public function testPartiallyRateLimitedBatchOnlyRequeuesThrottledOperations(): void
    {
        [$op1, $op2, $op3] = [self::operation('1'), self::operation('2'), self::operation('3')];
        $this->repository->queue = [$op1, $op2, $op3];

        $handler = $this->handler(self::processor(static function (array $operations) use ($op1, $op2, $op3): ProcessResult {
            $result = new ProcessResult();
            $result->addSuccess($op1);
            $result->addRateLimited($op2, null);
            $result->addSuccess($op3);

            return $result;
        }));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([[$op1, $op3]], $this->repository->successCalls);
        self::assertSame([], $this->repository->failedCalls, 'throttling must not burn attempts');
        self::assertSame([[$op2]], $this->repository->releaseCalls);

        self::assertCount(1, $this->dispatched);
        $delay = $this->dispatched[0]->last(DelayStamp::class);
        self::assertNotNull($delay);
        self::assertSame(7000, $delay->getDelay());
    }

    public function testRateLimitedRetryAfterDrivesTheDelay(): void
    {
        $op = self::operation('1');
        $this->repository->queue = [$op];

        $handler = $this->handler(self::processor(static function () use ($op): ProcessResult {
            $result = new ProcessResult();
            $result->addRateLimited($op, 12);

            return $result;
        }));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertCount(1, $this->dispatched);
        self::assertSame(12000, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testThrownRateLimitStillRequeuesWholeBatch(): void
    {
        [$op1, $op2] = [self::operation('1'), self::operation('2')];
        $this->repository->queue = [$op1, $op2];

        $handler = $this->handler(self::processor(static fn (): ProcessResult => throw new RateLimitException('', 5)));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([], $this->repository->successCalls);
        self::assertSame([], $this->repository->failedCalls);
        self::assertSame([[$op1, $op2]], $this->repository->releaseCalls);
        self::assertSame(5000, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
    }

    private static function succeedAll(): \Closure
    {
        return static function (array $operations): ProcessResult {
            $result = new ProcessResult();
            foreach ($operations as $operation) {
                $result->addSuccess($operation);
            }

            return $result;
        };
    }

    private static function neverCalled(): \Closure
    {
        return static fn (): ProcessResult => throw new \LogicException('The processor must not be called.');
    }

    public function testGroupOfAPlatformWithoutProcessorIsFailed(): void
    {
        $this->repository->queue = [self::operation('1')];
        $handler = $this->handler(self::processor(self::neverCalled()));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'batch'));

        self::assertSame(0, $this->repository->resetStaleCalls);
        self::assertSame([], $this->repository->dequeueLimits, 'nothing is claimed');
        self::assertSame([['batch', 'No processor is registered for platform "google": configure wallet_kit.google or purge these operations.']], $this->repository->failedGroups);
        self::assertSame([], $this->dispatched, 'no retry: nothing will ever process them');
    }

    public function testProcessorThatCannotBeCreatedDelaysTheGroupWithoutClaimingIt(): void
    {
        $this->repository->queue = [self::operation('1')];

        $handler = new ProcessPendingOperationsHandler(
            $this->repository,
            $this->bus(),
            new ServiceLocator(['apple' => static fn (): PendingOperationProcessorInterface => throw new \RuntimeException('Unreadable APNs key.')]),
            ['apple' => ['pushBatchSize' => 50, 'pushBatchInterval' => 30]],
        );

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([], $this->repository->dequeueLimits, 'nothing is claimed');
        self::assertSame([], $this->repository->failedCalls);
        self::assertSame([], $this->repository->failedGroups, 'a configuration fix must not lose operations');
        self::assertCount(1, $this->repository->queue);
        self::assertCount(1, $this->dispatched);
        self::assertSame(300000, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testABrokenProcessorDoesNotPreventOtherPlatforms(): void
    {
        $googleOperation = new PendingOperation(WalletPlatformEnum::GOOGLE, 'batch', []);
        $this->repository->queue = [$googleOperation];
        $this->repository->pendingOverride = 0;

        $handler = new ProcessPendingOperationsHandler(
            $this->repository,
            $this->bus(),
            new ServiceLocator([
                'samsung' => static fn (): PendingOperationProcessorInterface => throw new \RuntimeException('Unreadable Samsung key.'),
                'google' => static fn (): PendingOperationProcessorInterface => self::processor(self::succeedAll(), WalletPlatformEnum::GOOGLE),
            ]),
            [],
        );

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'batch'));

        self::assertSame([[$googleOperation]], $this->repository->successCalls);
    }

    public function testPermanentFailuresAreFailedAtOnce(): void
    {
        [$op1, $op2] = [self::operation('1'), self::operation('2')];
        $this->repository->queue = [$op1, $op2];
        $this->repository->pendingOverride = 0;

        $handler = $this->handler(self::processor(static function () use ($op1, $op2): ProcessResult {
            $result = new ProcessResult();
            $result->addFailure($op1, 'HTTP 404', true);
            $result->addFailure($op2, 'HTTP 503');

            return $result;
        }));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        // maxAttempts 0: the repository moves the operation to "failed" whatever its attempts.
        self::assertSame([
            [[$op1], 'HTTP 404', 0],
            [[$op2], 'HTTP 503', 5],
        ], $this->repository->failedCalls);
    }

    public function testThrownPermanentFailureFailsTheBatchAtOnce(): void
    {
        $op = self::operation('1');
        $this->repository->queue = [$op];
        $this->repository->pendingOverride = 0;

        $handler = $this->handler(self::processor(static fn (): ProcessResult => throw new PermanentOperationFailureException('corrupt')));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([[[$op], 'corrupt', 0]], $this->repository->failedCalls);
    }

    public function testEmptyDequeueDoesNothing(): void
    {
        $this->repository->pendingOverride = 3;
        $handler = $this->handler(self::processor(self::neverCalled()));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame(1, $this->repository->resetStaleCalls);
        self::assertSame([50], $this->repository->dequeueLimits);
        self::assertSame([], $this->repository->successCalls);
        self::assertSame([], $this->repository->failedCalls);
        self::assertSame([], $this->dispatched, 'No re-dispatch when nothing was dequeued, even if countPending() > 0.');
    }

    /**
     * @return iterable<string, array{WalletPlatformEnum, array<string, array<string, int>>, int, int}>
     */
    public static function provideBatchConfigs(): iterable
    {
        yield 'defaults without config' => [WalletPlatformEnum::APPLE, [], 50, 1000];
        yield 'apple ignores api keys' => [WalletPlatformEnum::APPLE, ['apple' => ['apiBatchSize' => 3, 'apiBatchInterval' => 9]], 50, 1000];
        yield 'apple ignores other platforms' => [WalletPlatformEnum::APPLE, ['google' => ['apiBatchSize' => 2]], 50, 1000];
        yield 'apple uses push keys' => [WalletPlatformEnum::APPLE, ['apple' => ['pushBatchSize' => 3, 'pushBatchInterval' => 4, 'apiBatchSize' => 99]], 3, 4000];
        yield 'google uses api keys' => [WalletPlatformEnum::GOOGLE, ['google' => ['apiBatchSize' => 6, 'apiBatchInterval' => 2, 'pushBatchSize' => 99]], 6, 2000];
        yield 'samsung uses api keys' => [WalletPlatformEnum::SAMSUNG, ['samsung' => ['apiBatchSize' => 6, 'apiBatchInterval' => 2, 'pushBatchSize' => 99]], 6, 2000];
    }

    /**
     * @param array<string, array<string, int>> $batchConfig
     */
    #[DataProvider('provideBatchConfigs')]
    public function testBatchSizeAndIntervalComeFromThePlatformConfig(WalletPlatformEnum $platform, array $batchConfig, int $expectedLimit, int $expectedDelayMs): void
    {
        $this->repository->queue = [new PendingOperation($platform, 'batch', [])];
        $this->repository->pendingOverride = 1;
        $handler = $this->handler(self::processor(self::succeedAll(), $platform), batchConfig: $batchConfig);

        $handler(new ProcessPendingOperationsMessage($platform, 'batch'));

        self::assertSame([$expectedLimit], $this->repository->dequeueLimits);
        self::assertSame($expectedDelayMs, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testSuccessesAndFailuresAreAccountedIndividually(): void
    {
        [$op1, $op2, $op3] = [self::operation('1'), self::operation('2'), self::operation('3')];
        $this->repository->queue = [$op1, $op2, $op3];
        $this->repository->pendingOverride = 0;

        $handler = $this->handler(self::processor(static function () use ($op1, $op2, $op3): ProcessResult {
            $result = new ProcessResult();
            $result->addSuccess($op1);
            $result->addFailure($op2, 'boom 2');
            $result->addFailure($op3, 'boom 3');

            return $result;
        }));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([[$op1]], $this->repository->successCalls);
        // Each failure is marked on its own, with its own error and the MAX_ATTEMPTS cap (5).
        self::assertSame([
            [[$op2], 'boom 2', 5],
            [[$op3], 'boom 3', 5],
        ], $this->repository->failedCalls);
        self::assertSame([], $this->dispatched);
    }

    public function testRedispatchesWhenOperationsRemainPending(): void
    {
        [$op1, $op2, $op3] = [self::operation('1'), self::operation('2'), self::operation('3')];
        $this->repository->queue = [$op1, $op2, $op3];

        $handler = $this->handler(self::processor(self::succeedAll()), batchConfig: ['apple' => ['pushBatchSize' => 2, 'pushBatchInterval' => 3]]);

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'group-42'));

        self::assertSame([[$op1, $op2]], $this->repository->successCalls);
        self::assertSame([$op3], $this->repository->queue);
        self::assertCount(1, $this->dispatched);
        $message = $this->dispatched[0]->getMessage();
        self::assertInstanceOf(ProcessPendingOperationsMessage::class, $message);
        self::assertSame(WalletPlatformEnum::APPLE, $message->platform);
        self::assertSame('group-42', $message->batchGroupId);
        self::assertSame(3000, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testTheLoopKeepsItsLeaseWhileOperationsRemainAndReleasesItOnceDrained(): void
    {
        $this->repository->queue = [self::operation('1'), self::operation('2'), self::operation('3')];
        $handler = $this->handler(self::processor(self::succeedAll()), batchConfig: ['apple' => ['pushBatchSize' => 2, 'pushBatchInterval' => 10]]);

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertCount(1, $this->dispatched);
        $next = $this->dispatched[0]->getMessage();
        self::assertInstanceOf(ProcessPendingOperationsMessage::class, $next);
        self::assertNotNull($next->loopLeaseToken, 'the re-dispatched message carries the loop lease');
        self::assertSame($next->loopLeaseToken, $this->repository->leases['batch'][0]);
        // Past the next turn (10 s) plus 3 intervals.
        self::assertEqualsWithDelta((new \DateTimeImmutable('+40 seconds'))->getTimestamp(), $this->repository->leases['batch'][1]->getTimestamp(), 2);

        $handler($next);

        self::assertSame([2, 2], $this->repository->dequeueLimits);
        self::assertCount(1, $this->dispatched, 'drained: no further turn');
        self::assertSame([], $this->repository->leases, 'drained: the lease is released');
    }

    public function testAMessageOutsideTheActiveLoopDoesNothing(): void
    {
        $this->repository->queue = [self::operation('1')];
        $this->repository->leases['batch'] = ['other-loop', new \DateTimeImmutable('+1 minute')];
        $handler = $this->handler(self::processor(self::neverCalled()));

        // A message from the recover/retry commands, and a loop that lost its lease.
        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));
        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch', 'stale-loop'));

        self::assertSame([], $this->repository->dequeueLimits, 'nothing is claimed');
        self::assertSame([], $this->dispatched, 'no second loop is started');
        self::assertSame('other-loop', $this->repository->leases['batch'][0]);
    }

    public function testAnExpiredLeaseIsTakenOver(): void
    {
        $op = self::operation('1');
        $this->repository->queue = [$op];
        $this->repository->pendingOverride = 0;
        $this->repository->leases['batch'] = ['crashed-loop', new \DateTimeImmutable('-1 second')];
        $handler = $this->handler(self::processor(self::succeedAll()));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([[$op]], $this->repository->successCalls);
        self::assertSame([], $this->repository->leases, 'taken over, then released once drained');
    }

    public function testOperationsPutBackJustBeforeTheLeaseIsReleasedAreNotOrphaned(): void
    {
        $this->repository->queue = [self::operation('1')];
        $handler = $this->handler(self::processor(self::succeedAll()));
        $this->repository->countPendingSequence = [0, 2]; // the retry command re-queues operations meanwhile

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertCount(1, $this->dispatched);
        self::assertArrayHasKey('batch', $this->repository->leases);
    }

    public function testUnexpectedProcessorExceptionFailsTheBatchInsteadOfOrphaningIt(): void
    {
        [$op1, $op2] = [self::operation('1'), self::operation('2')];
        $this->repository->queue = [$op1, $op2];

        $handler = $this->handler(self::processor(static fn (): ProcessResult => throw new \RuntimeException('JWT minting failed')));

        // Must not throw: Messenger would retry the message while the rows stay "processing".
        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([[[$op1, $op2], 'JWT minting failed', 5]], $this->repository->failedCalls);
        self::assertSame([], $this->repository->releaseCalls);

        // The failed operations are pending again (attempts left): the group keeps moving.
        self::assertCount(1, $this->dispatched);
        self::assertSame(7000, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testOperationsWithoutOutcomeAreMarkedFailed(): void
    {
        [$op1, $op2] = [self::operation('1'), self::operation('2')];
        $this->repository->queue = [$op1, $op2];

        $handler = $this->handler(self::processor(static function () use ($op1): ProcessResult {
            $result = new ProcessResult();
            $result->addSuccess($op1);

            return $result; // $op2 forgotten
        }));

        $handler(new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'batch'));

        self::assertSame([[$op1]], $this->repository->successCalls);
        self::assertSame([[[$op2], 'Not accounted for by processor.', 5]], $this->repository->failedCalls);
    }
}

/**
 * @internal
 */
final class InMemoryPendingOperationRepository implements PendingOperationRepositoryInterface
{
    /** @var list<PendingOperation> */
    public array $queue = [];

    /** @var list<list<PendingOperation>> */
    public array $successCalls = [];

    /** @var list<array{list<PendingOperation>, string, int}> */
    public array $failedCalls = [];

    /** @var list<int> limit passed to each dequeue() call */
    public array $dequeueLimits = [];

    public int $resetStaleCalls = 0;

    /** @var list<int> values countPending() returns first, one per call */
    public array $countPendingSequence = [];

    /** When set, countPending() returns this value instead of the derived count. */
    public ?int $pendingOverride = null;

    /** @var list<list<PendingOperation>> */
    public array $releaseCalls = [];

    /** @var list<array{string, string}> */
    public array $failedGroups = [];

    /** @var array<string, array{string, \DateTimeImmutable}> batch group => [lease token, lease until] */
    public array $leases = [];

    /** Clock of the leases; null: the current time. */
    public ?\DateTimeImmutable $now = null;

    public function enqueue(array $operations): void
    {
        array_push($this->queue, ...$operations);
    }

    public function dequeue(string $batchGroupId, int $limit): array
    {
        $this->dequeueLimits[] = $limit;
        $claimed = \array_slice($this->queue, 0, $limit);
        $this->queue = \array_slice($this->queue, $limit);

        return $claimed;
    }

    public function markSuccess(array $operations): void
    {
        $this->successCalls[] = array_values($operations);
    }

    public function markFailed(array $operations, string $error, int $maxAttempts): void
    {
        $this->failedCalls[] = [array_values($operations), $error, $maxAttempts];
    }

    public function release(array $operations): void
    {
        $this->releaseCalls[] = array_values($operations);
    }

    public function resetStaleProcessing(\DateTimeImmutable $olderThan): int
    {
        ++$this->resetStaleCalls;

        return 0;
    }

    public function countPending(string $batchGroupId): int
    {
        if ([] !== $this->countPendingSequence) {
            return array_shift($this->countPendingSequence);
        }

        if (null !== $this->pendingOverride) {
            return $this->pendingOverride;
        }

        // Operations handed back via markFailed()/release() would be pending again in a real store.
        return \count($this->queue) + \count($this->failedCalls) + \count($this->releaseCalls);
    }

    public function findPendingBatchGroups(bool $onlyWithoutActiveLoop = false): array
    {
        return [];
    }

    public function acquireLoopLease(string $batchGroupId, string $token, \DateTimeImmutable $until): bool
    {
        if (\array_key_exists($batchGroupId, $this->leases)) {
            [$holder, $leaseUntil] = $this->leases[$batchGroupId];

            if ($holder !== $token && $leaseUntil >= ($this->now ?? new \DateTimeImmutable())) {
                return false;
            }
        }

        $this->leases[$batchGroupId] = [$token, $until];

        return true;
    }

    public function releaseLoopLease(string $batchGroupId, string $token): void
    {
        if (\array_key_exists($batchGroupId, $this->leases) && $token === $this->leases[$batchGroupId][0]) {
            unset($this->leases[$batchGroupId]);
        }
    }

    public function failPendingBatchGroup(string $batchGroupId, string $error): int
    {
        $this->failedGroups[] = [$batchGroupId, $error];
        $count = \count($this->queue);
        $this->queue = [];

        return $count;
    }

    public function findFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, int $limit = 50, int $offset = 0): array
    {
        return [];
    }

    public function countFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        return 0;
    }

    public function retryFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?array $ids = null): array
    {
        return [];
    }

    public function purgeFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        return 0;
    }
}
