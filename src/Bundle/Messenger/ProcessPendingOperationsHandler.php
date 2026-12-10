<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Messenger;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\PendingOperationProcessorInterface;
use Jolicode\WalletKit\Bundle\Processor\ProcessResult;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

#[AsMessageHandler]
final class ProcessPendingOperationsHandler
{
    private const MAX_ATTEMPTS = 5;

    /** @var array<string, PendingOperationProcessorInterface> */
    private readonly array $processorMap;

    /**
     * @param iterable<PendingOperationProcessorInterface> $processors
     * @param array<string, array<string, int>>            $batchConfig
     */
    public function __construct(
        private readonly PendingOperationRepositoryInterface $repository,
        private readonly MessageBusInterface $messageBus,
        iterable $processors,
        private readonly array $batchConfig,
        ?LoggerInterface $logger = null,
    ) {
        $map = [];
        foreach ($processors as $processor) {
            $map[$processor->supports()->value] = $processor;
        }
        $this->processorMap = $map;
        $this->logger = $logger ?? new NullLogger();
    }

    private readonly LoggerInterface $logger;

    public function __invoke(ProcessPendingOperationsMessage $message): void
    {
        $platformValue = $message->platform->value;

        if (!\array_key_exists($platformValue, $this->processorMap)) {
            return;
        }

        $processor = $this->processorMap[$platformValue];

        $batchSize = 50;
        $batchInterval = 1;

        if (\array_key_exists($platformValue, $this->batchConfig)) {
            $config = $this->batchConfig[$platformValue];

            $batchSizeKey = 'apple' === $platformValue ? 'pushBatchSize' : 'apiBatchSize';
            $batchIntervalKey = 'apple' === $platformValue ? 'pushBatchInterval' : 'apiBatchInterval';

            if (\array_key_exists($batchSizeKey, $config)) {
                $batchSize = (int) $config[$batchSizeKey];
            }
            if (\array_key_exists($batchIntervalKey, $config)) {
                $batchInterval = (int) $config[$batchIntervalKey];
            }
        }

        $this->repository->resetStaleProcessing(new \DateTimeImmutable('-10 minutes'));

        $operations = $this->repository->dequeue($message->batchGroupId, $batchSize);

        if (0 === \count($operations)) {
            return;
        }

        try {
            $result = $processor->process($operations);
        } catch (RateLimitException $e) {
            // Platform throttling: put the whole batch back and retry after a delay.
            $this->repository->release($operations);
            $this->dispatchRetry($message, $e->retryAfterSeconds ?? $batchInterval);

            return;
        } catch (\Throwable $e) {
            // Never leave a claimed batch stuck in "processing": count the attempt
            // and keep the batch group moving (failed for good once attempts cap).
            $this->logger->error(\sprintf('Processing a batch of pending wallet operations for %s failed.', $platformValue), [
                'batch_group_id' => $message->batchGroupId,
                'exception' => $e,
            ]);
            $this->repository->markFailed($operations, $e->getMessage(), self::MAX_ATTEMPTS);
            $this->dispatchRetryIfPending($message, $batchInterval);

            return;
        }

        // Operations are accounted individually: successes are removed, failures
        // go back to pending (or failed once attempts cap) with their own error.
        $this->repository->markSuccess($result->getSuccesses());

        foreach ($result->getFailures() as ['operation' => $operation, 'error' => $error]) {
            $this->repository->markFailed([$operation], $error, self::MAX_ATTEMPTS);
        }
        $failedCount = \count($result->getFailures());

        $unaccounted = self::unaccounted($operations, $result);

        if ([] !== $unaccounted) {
            $this->repository->markFailed($unaccounted, 'Not accounted for by processor.', self::MAX_ATTEMPTS);
            $failedCount += \count($unaccounted);
        }

        if ($failedCount > 0) {
            $this->logger->error(
                \sprintf('Failed to process %d pending wallet operation(s) for %s.', $failedCount, $platformValue),
            );
        }

        $rateLimited = $result->getRateLimited();

        if ([] !== $rateLimited) {
            // Only the throttled operations go back (without burning attempts):
            // operations the platform accepted are never re-sent.
            $this->repository->release($rateLimited);
            $this->dispatchRetry($message, $result->getRetryAfterSeconds() ?? $batchInterval);

            return;
        }

        $this->dispatchRetryIfPending($message, $batchInterval);
    }

    /**
     * Claimed operations the processor reported no outcome for.
     *
     * @param PendingOperation[] $operations
     *
     * @return PendingOperation[]
     */
    private static function unaccounted(array $operations, ProcessResult $result): array
    {
        $accounted = [];

        foreach ([...$result->getSuccesses(), ...array_column($result->getFailures(), 'operation'), ...$result->getRateLimited()] as $operation) {
            $accounted[spl_object_id($operation)] = true;
        }

        return array_values(array_filter(
            $operations,
            static fn (PendingOperation $operation): bool => !\array_key_exists(spl_object_id($operation), $accounted),
        ));
    }

    private function dispatchRetryIfPending(ProcessPendingOperationsMessage $message, int $delaySeconds): void
    {
        if ($this->repository->countPending($message->batchGroupId) > 0) {
            $this->dispatchRetry($message, $delaySeconds);
        }
    }

    private function dispatchRetry(ProcessPendingOperationsMessage $message, int $delaySeconds): void
    {
        $this->messageBus->dispatch(
            new ProcessPendingOperationsMessage($message->platform, $message->batchGroupId),
            [new DelayStamp($delaySeconds * 1000)],
        );
    }
}
