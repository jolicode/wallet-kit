<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Messenger;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\PendingOperationProcessorInterface;
use Jolicode\WalletKit\Bundle\Processor\ProcessResult;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Exception\Api\PermanentOperationFailureException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

#[AsMessageHandler]
final class ProcessPendingOperationsHandler
{
    private const MAX_ATTEMPTS = 5;

    /** Seconds before trying again a group whose processor could not be created. */
    private const PROCESSOR_UNAVAILABLE_RETRY_DELAY = 300;

    /** The loop lease of a batch group lasts this many batch intervals past the next turn. */
    private const LEASE_INTERVALS = 3;

    private readonly LoggerInterface $logger;

    /**
     * @param ContainerInterface                $processors  processors keyed by platform value ("apple", "google", "samsung"),
     *                                                       built only when a batch of their platform is processed
     * @param array<string, array<string, int>> $batchConfig
     */
    public function __construct(
        private readonly PendingOperationRepositoryInterface $repository,
        private readonly MessageBusInterface $messageBus,
        private readonly ContainerInterface $processors,
        private readonly array $batchConfig,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(ProcessPendingOperationsMessage $message): void
    {
        $platformValue = $message->platform->value;

        if (!$this->processors->has($platformValue)) {
            // Nothing will ever process these rows: fail them so they show up in
            // wallet-kit:pending-operations:list instead of staying pending forever.
            $this->logger->warning(\sprintf('No pending-operation processor is registered for %s: failing its batch group.', $platformValue), [
                'platform' => $platformValue,
                'batch_group_id' => $message->batchGroupId,
            ]);
            $this->repository->failPendingBatchGroup($message->batchGroupId, self::missingProcessorError($platformValue));

            $this->releaseLoopLease($message);

            return;
        }

        [$batchSize, $batchInterval] = $this->batchSettings($platformValue);

        // One loop per batch group: a message that is not part of the loop holding
        // the group's lease (recover, retry, a duplicate) stops here, so the group
        // never gets more than one batch per interval.
        $message = new ProcessPendingOperationsMessage($message->platform, $message->batchGroupId, $message->loopLeaseToken ?? bin2hex(random_bytes(16)));
        \assert(null !== $message->loopLeaseToken);

        if (!$this->repository->acquireLoopLease($message->batchGroupId, $message->loopLeaseToken, self::leaseUntil(0, $batchInterval))) {
            $this->logger->debug(\sprintf('Another loop is processing the %s batch group: nothing to do.', $platformValue), [
                'batch_group_id' => $message->batchGroupId,
            ]);

            return;
        }

        try {
            /** @var PendingOperationProcessorInterface $processor */
            $processor = $this->processors->get($platformValue);
        } catch (\Throwable $e) {
            // The processor (or its client, credentials…) cannot be built, e.g. an
            // unreadable key file. Nothing was claimed yet: try again later rather
            // than failing operations a configuration fix would let through.
            $this->logger->error(\sprintf('The pending-operation processor for %s could not be created.', $platformValue), [
                'batch_group_id' => $message->batchGroupId,
                'exception' => $e,
            ]);
            $this->dispatchRetry($message, max($batchInterval, self::PROCESSOR_UNAVAILABLE_RETRY_DELAY));

            return;
        }

        $this->repository->resetStaleProcessing(new \DateTimeImmutable('-10 minutes'));

        $operations = $this->repository->dequeue($message->batchGroupId, $batchSize);

        if (0 === \count($operations)) {
            $this->releaseLoopLease($message);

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
            $this->repository->markFailed($operations, $e->getMessage(), $e instanceof PermanentOperationFailureException ? 0 : self::MAX_ATTEMPTS);
            $this->dispatchRetryIfPending($message, $batchInterval);

            return;
        }

        // Operations are accounted individually: successes are removed, failures
        // go back to pending (or failed once attempts cap) with their own error.
        $this->repository->markSuccess($result->getSuccesses());

        $permanentCount = 0;

        foreach ($result->getFailures() as ['operation' => $operation, 'error' => $error]) {
            $permanent = $result->isPermanentFailure($operation);
            // A permanent failure goes to "failed" at once (attempts >= 0), no retry.
            $this->repository->markFailed([$operation], $error, $permanent ? 0 : self::MAX_ATTEMPTS);

            if ($permanent) {
                ++$permanentCount;
            }
        }
        $failedCount = \count($result->getFailures());

        $unaccounted = self::unaccounted($operations, $result);

        if ([] !== $unaccounted) {
            $this->repository->markFailed($unaccounted, 'Not accounted for by processor.', self::MAX_ATTEMPTS);
            $failedCount += \count($unaccounted);
        }

        if ($failedCount > 0) {
            $this->logger->error(
                \sprintf('Failed to process %d pending wallet operation(s) for %s (%d permanently).', $failedCount, $platformValue, $permanentCount),
                ['batch_group_id' => $message->batchGroupId],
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
     * @return array{int, int} batch size, batch interval in seconds
     */
    private function batchSettings(string $platformValue): array
    {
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

        return [$batchSize, $batchInterval];
    }

    public static function missingProcessorError(string $platform): string
    {
        return \sprintf('No processor is registered for platform "%s": configure wallet_kit.%s or purge these operations.', $platform, $platform);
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

            return;
        }

        // Drained: end the loop. Operations put back to pending meanwhile (retry
        // command) found the lease taken and dispatched nothing: check again.
        $this->releaseLoopLease($message);

        if ($this->repository->countPending($message->batchGroupId) > 0) {
            $this->dispatchRetry($message, $delaySeconds);
        }
    }

    /**
     * Extends the loop lease past the next turn, then schedules that turn. A loop
     * that lost its lease (expired and taken by another loop) stops here.
     */
    private function dispatchRetry(ProcessPendingOperationsMessage $message, int $delaySeconds): void
    {
        \assert(null !== $message->loopLeaseToken);

        if (!$this->repository->acquireLoopLease($message->batchGroupId, $message->loopLeaseToken, self::leaseUntil($delaySeconds, $this->batchSettings($message->platform->value)[1]))) {
            $this->logger->info('The loop lease of the batch group was taken over by another loop: this one stops.', [
                'batch_group_id' => $message->batchGroupId,
            ]);

            return;
        }

        $this->messageBus->dispatch($message, [new DelayStamp($delaySeconds * 1000)]);
    }

    private function releaseLoopLease(ProcessPendingOperationsMessage $message): void
    {
        if (null !== $message->loopLeaseToken) {
            $this->repository->releaseLoopLease($message->batchGroupId, $message->loopLeaseToken);
        }
    }

    private static function leaseUntil(int $delaySeconds, int $batchInterval): \DateTimeImmutable
    {
        return new \DateTimeImmutable(\sprintf('+%d seconds', max(0, $delaySeconds) + self::LEASE_INTERVALS * max(1, $batchInterval)));
    }
}
