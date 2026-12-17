<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Command;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

/**
 * Records the calls of the failed-operation commands.
 *
 * @internal
 */
final class FailedOperationsRepositorySpy implements PendingOperationRepositoryInterface
{
    /** @var list<PendingOperation> */
    public array $failed = [];

    public int $failedCount = 0;

    /** @var array<string, list<array{platform: WalletPlatformEnum, batchGroupId: string, count: int}>> platform value ("" for all) => groups retryFailed() returns */
    public array $retryGroups = [];

    /** @var list<string> batch groups a processing loop holds the lease of */
    public array $activeLoops = [];

    /** @var list<list<mixed>> method name, then the arguments */
    public array $calls = [];

    public function enqueue(array $operations): void
    {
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

    /**
     * The groups retryFailed() returned, minus those of $activeLoops when only
     * groups without an active loop are asked for.
     */
    public function findPendingBatchGroups(bool $onlyWithoutActiveLoop = false): array
    {
        $groups = [];

        foreach ($this->retryGroups as $platformGroups) {
            foreach ($platformGroups as $group) {
                if (!$onlyWithoutActiveLoop || !\in_array($group['batchGroupId'], $this->activeLoops, true)) {
                    $groups[] = ['platform' => $group['platform'], 'batchGroupId' => $group['batchGroupId']];
                }
            }
        }

        return $groups;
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
        $this->calls[] = ['findFailed', $platform, $batchGroupId, $limit, $offset];

        return \array_slice($this->failed, $offset, $limit);
    }

    public function countFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        $this->calls[] = ['countFailed', $platform, $batchGroupId, $olderThan, $ids];

        return $this->failedCount;
    }

    public function retryFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?array $ids = null): array
    {
        $this->calls[] = ['retryFailed', $platform, $batchGroupId, $ids];

        return $this->retryGroups[$platform->value ?? ''] ?? [];
    }

    public function purgeFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        $this->calls[] = ['purgeFailed', $platform, $batchGroupId, $olderThan, $ids];

        return $this->failedCount;
    }
}
