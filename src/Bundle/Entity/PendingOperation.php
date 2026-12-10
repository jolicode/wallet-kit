<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

// Column names are explicit: the raw SQL of DoctrinePendingOperationRepository
// relies on them, whatever naming strategy the application configures.
#[ORM\Entity]
#[ORM\Table(name: 'wallet_kit_pending_operation')]
#[ORM\Index(name: 'wallet_kit_pending_operation_claim_idx', columns: ['batch_group_id', 'status', 'id'])]
#[ORM\Index(name: 'wallet_kit_pending_operation_stale_idx', columns: ['status', 'processing_started_at'])]
final class PendingOperation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    public ?int $id = null;

    #[ORM\Column(name: 'platform', type: 'string', length: 20, enumType: WalletPlatformEnum::class)]
    public WalletPlatformEnum $platform;

    #[ORM\Column(name: 'batch_group_id', type: 'string', length: 255)]
    public string $batchGroupId;

    #[ORM\Column(name: 'payload', type: 'json')]
    public array $payload;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'status', type: 'string', length: 20, enumType: PendingOperationStatusEnum::class)]
    public PendingOperationStatusEnum $status;

    #[ORM\Column(name: 'attempts', type: 'integer')]
    public int $attempts = 0;

    #[ORM\Column(name: 'last_error', type: 'text', nullable: true)]
    public ?string $lastError = null;

    #[ORM\Column(name: 'processing_started_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $processingStartedAt = null;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        WalletPlatformEnum $platform,
        string $batchGroupId,
        array $payload,
    ) {
        $this->platform = $platform;
        $this->batchGroupId = $batchGroupId;
        $this->payload = $payload;
        $this->createdAt = new \DateTimeImmutable();
        $this->status = PendingOperationStatusEnum::PENDING;
    }
}
