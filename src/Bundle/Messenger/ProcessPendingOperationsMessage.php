<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Messenger;

use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

final class ProcessPendingOperationsMessage
{
    /**
     * @param string|null $loopLeaseToken set by the handler on the messages it re-dispatches: the
     *                                    token of the loop lease of the batch group. Without one,
     *                                    the message starts a loop unless another one holds the lease.
     */
    public function __construct(
        public readonly WalletPlatformEnum $platform,
        public readonly string $batchGroupId,
        public readonly ?string $loopLeaseToken = null,
    ) {
    }
}
