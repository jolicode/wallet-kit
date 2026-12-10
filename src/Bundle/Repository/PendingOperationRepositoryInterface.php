<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

interface PendingOperationRepositoryInterface
{
    /**
     * @param PendingOperation[] $operations
     */
    public function enqueue(array $operations): void;

    /**
     * Atomically claims up to $limit pending operations for processing.
     *
     * Uses a database-specific locking strategy (FOR UPDATE SKIP LOCKED where the
     * database supports it) to ensure no two workers claim the same rows. Claimed rows are marked as
     * "processing" with attempts incremented and processingStartedAt set.
     *
     * @return PendingOperation[]
     */
    public function dequeue(string $batchGroupId, int $limit): array;

    /**
     * Permanently removes successfully processed operations.
     *
     * @param PendingOperation[] $operations
     */
    public function markSuccess(array $operations): void;

    /**
     * Marks operations as pending again (for retry) or failed (if max attempts reached).
     *
     * @param PendingOperation[] $operations
     */
    public function markFailed(array $operations, string $error, int $maxAttempts): void;

    /**
     * Hands claimed operations back to the queue without consuming an attempt
     * (status "pending", the attempt counted by dequeue() undone). Used for
     * platform throttling, which says nothing about the operation itself.
     *
     * @param PendingOperation[] $operations
     */
    public function release(array $operations): void;

    /**
     * Resets "processing" operations that have been stuck longer than $olderThan
     * back to "pending" so they can be retried. Used to recover from crashed workers.
     */
    public function resetStaleProcessing(\DateTimeImmutable $olderThan): int;

    public function countPending(string $batchGroupId): int;

    /**
     * Every (platform, batch group) that still has pending operations, so a
     * recovery job can re-dispatch the groups no message is driving anymore.
     *
     * @return list<array{platform: WalletPlatformEnum, batchGroupId: string}>
     */
    public function findPendingBatchGroups(): array;
}
