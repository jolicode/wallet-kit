<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

final class InMemoryPendingOperationRepository implements PendingOperationRepositoryInterface
{
    /** @var list<PendingOperation> */
    public array $enqueued = [];

    /** @var list<int> size of each enqueue() call */
    public array $enqueueCallSizes = [];

    public function enqueue(array $operations): void
    {
        $this->enqueueCallSizes[] = \count($operations);

        foreach ($operations as $operation) {
            $this->enqueued[] = $operation;
        }
    }

    public function dequeue(string $batchGroupId, int $limit): array
    {
        return [];
    }

    public function markSuccess(array $operations): void
    {
    }

    public function markFailed(array $operations, string $error, int $maxAttempts): void
    {
    }

    public function release(array $operations): void
    {
    }

    public function resetStaleProcessing(\DateTimeImmutable $olderThan): int
    {
        return 0;
    }

    public function countPending(string $batchGroupId): int
    {
        return 0;
    }

    public function findPendingBatchGroups(bool $onlyWithoutActiveLoop = false): array
    {
        return [];
    }

    public function acquireLoopLease(string $batchGroupId, string $token, \DateTimeImmutable $until): bool
    {
        return true;
    }

    public function releaseLoopLease(string $batchGroupId, string $token): void
    {
    }

    public function failPendingBatchGroup(string $batchGroupId, string $error): int
    {
        return 0;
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
