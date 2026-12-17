<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Marks a batch group as driven by a processing loop (a chain of
 * ProcessPendingOperationsMessage re-dispatching itself) until $leaseUntil, so
 * the recover and retry commands do not start a second loop for it.
 *
 * Only mapped for the schema: DoctrinePendingOperationRepository reads and
 * writes the rows with plain SQL.
 */
#[ORM\Entity]
#[ORM\Table(name: 'wallet_kit_pending_operation_loop_lease')]
final class PendingOperationLoopLease
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'batch_group_id', type: 'string', length: 255)]
        public string $batchGroupId,
        #[ORM\Column(name: 'lease_token', type: 'string', length: 64)]
        public string $leaseToken,
        #[ORM\Column(name: 'lease_until', type: 'datetime_immutable')]
        public \DateTimeImmutable $leaseUntil,
    ) {
    }
}
