<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Processor;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

interface PendingOperationProcessorInterface
{
    public function supports(): WalletPlatformEnum;

    /**
     * Processes the claimed operations and reports every operation outcome.
     *
     * Rate-limiting: processors either record throttled operations individually
     * (ProcessResult::addRateLimited(), e.g. one APNs token answered 429) or throw
     * RateLimitException to hand the whole batch back. Either way the Messenger
     * handler re-queues those operations, without consuming attempts, behind a
     * delayed re-dispatch. All other per-operation problems (corrupt payload,
     * unknown operation type, failed API call) are recorded as failures.
     *
     * @param PendingOperation[] $operations
     */
    public function process(array $operations): ProcessResult;
}
