<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Processor;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;

/**
 * Per-operation outcome of a processor run: success, failure or rate-limited.
 * Operations listed in no collection should never occur — processors must
 * account for every claim.
 */
final class ProcessResult
{
    /** @var PendingOperation[] operations completed successfully */
    private array $successes = [];

    /** @var array<int, array{operation: PendingOperation, error: string}> */
    private array $failures = [];

    /** @var array<int, true> spl_object_id of the operations that failed permanently */
    private array $permanentFailures = [];

    /** @var PendingOperation[] operations the platform throttled, to retry later without burning attempts */
    private array $rateLimited = [];

    private ?int $retryAfterSeconds = null;

    public function addSuccess(PendingOperation $operation): void
    {
        $this->successes[] = $operation;
    }

    /**
     * Records a failed operation. A permanent failure (the platform will never
     * accept it: invalid payload, unknown resource…) is moved to "failed" at
     * once instead of being retried until the attempts cap.
     */
    public function addFailure(PendingOperation $operation, string $error, bool $permanent = false): void
    {
        $this->failures[] = ['operation' => $operation, 'error' => $error];

        if ($permanent) {
            $this->permanentFailures[spl_object_id($operation)] = true;
        }
    }

    /**
     * Whether the operation was recorded with addFailure(..., permanent: true).
     */
    public function isPermanentFailure(PendingOperation $operation): bool
    {
        return \array_key_exists(spl_object_id($operation), $this->permanentFailures);
    }

    /**
     * Records an operation the platform throttled (e.g. APNs 429 for one token)
     * while the rest of the batch went through.
     */
    public function addRateLimited(PendingOperation $operation, ?int $retryAfterSeconds = null): void
    {
        $this->rateLimited[] = $operation;

        if (null !== $retryAfterSeconds) {
            $this->retryAfterSeconds = max($this->retryAfterSeconds ?? 0, $retryAfterSeconds);
        }
    }

    /**
     * @return PendingOperation[]
     */
    public function getSuccesses(): array
    {
        return $this->successes;
    }

    /**
     * @return array<int, array{operation: PendingOperation, error: string}>
     */
    public function getFailures(): array
    {
        return $this->failures;
    }

    /**
     * @return PendingOperation[]
     */
    public function getRateLimited(): array
    {
        return $this->rateLimited;
    }

    /**
     * Longest Retry-After seen among rate-limited operations, if any was given.
     */
    public function getRetryAfterSeconds(): ?int
    {
        return $this->retryAfterSeconds;
    }
}
