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
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use PHPUnit\Framework\TestCase;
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

    private function handler(PendingOperationProcessorInterface $processor, int $interval = 7): ProcessPendingOperationsHandler
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message, array $stamps = []): Envelope {
            $envelope = Envelope::wrap($message, $stamps);
            $this->dispatched[] = $envelope;

            return $envelope;
        });

        return new ProcessPendingOperationsHandler(
            $this->repository,
            $bus,
            [$processor],
            ['apple' => ['pushBatchSize' => 50, 'pushBatchInterval' => $interval]],
        );
    }

    private static function processor(\Closure $process): PendingOperationProcessorInterface
    {
        return new class($process) implements PendingOperationProcessorInterface {
            public function __construct(private readonly \Closure $process)
            {
            }

            public function supports(): WalletPlatformEnum
            {
                return WalletPlatformEnum::APPLE;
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
        self::assertSame([[[$op2], 'rate-limited', \PHP_INT_MAX]], $this->repository->failedCalls);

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
        self::assertSame([[[$op1, $op2], 'rate-limited', \PHP_INT_MAX]], $this->repository->failedCalls);
        self::assertSame(5000, $this->dispatched[0]->last(DelayStamp::class)?->getDelay());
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

    public function enqueue(array $operations): void
    {
        array_push($this->queue, ...$operations);
    }

    public function dequeue(string $batchGroupId, int $limit): array
    {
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

    public function resetStaleProcessing(\DateTimeImmutable $olderThan): int
    {
        return 0;
    }

    public function countPending(string $batchGroupId): int
    {
        // Operations handed back via markFailed() would be pending again in a real store.
        return \count($this->queue) + \count($this->failedCalls);
    }
}
