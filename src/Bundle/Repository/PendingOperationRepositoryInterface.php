<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

interface PendingOperationRepositoryInterface
{
    /**
     * Stores new operations (their id is set). Only these rows are written: the
     * caller's own unit of work (other entities, pending changes) is left alone.
     *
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
     * @param bool $onlyWithoutActiveLoop skip the groups whose loop lease has not expired yet
     *                                    (a processing loop is driving them)
     *
     * @return list<array{platform: WalletPlatformEnum, batchGroupId: string}>
     */
    public function findPendingBatchGroups(bool $onlyWithoutActiveLoop = false): array;

    /**
     * Atomically takes (or extends) the loop lease of a batch group until $until.
     *
     * Succeeds when the group has no lease, when its lease has expired, or when
     * $token already holds it; fails while another token holds an unexpired lease.
     */
    public function acquireLoopLease(string $batchGroupId, string $token, \DateTimeImmutable $until): bool;

    /**
     * Drops the loop lease of a batch group, if $token holds it.
     */
    public function releaseLoopLease(string $batchGroupId, string $token): void;

    /**
     * Fails every "pending" or "processing" operation of a batch group at once
     * (e.g. no processor exists for its platform anymore).
     *
     * @return int number of operations failed
     */
    public function failPendingBatchGroup(string $batchGroupId, string $error): int;

    /**
     * "failed" operations, oldest first.
     *
     * @return list<PendingOperation>
     */
    public function findFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, int $limit = 50, int $offset = 0): array;

    /**
     * Counts "failed" operations matching every given filter.
     *
     * @param list<int>|null $ids
     */
    public function countFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int;

    /**
     * Puts the "failed" operations matching every given filter back to "pending"
     * (attempts reset, error cleared).
     *
     * @param list<int>|null $ids
     *
     * @return list<array{platform: WalletPlatformEnum, batchGroupId: string, count: int}> the batch groups that got operations back, to re-dispatch
     */
    public function retryFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?array $ids = null): array;

    /**
     * Deletes the "failed" operations matching every given filter.
     *
     * @param \DateTimeImmutable|null $olderThan only operations created before this date
     * @param list<int>|null          $ids
     *
     * @return int number of operations deleted
     */
    public function purgeFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int;
}
