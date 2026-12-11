<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Provisioning payload of access cards (digital keys, ID cards, tickets…).
 * Normalized to flat keys: "provision.data", "provision.interval".
 *
 * "data" is credential material: never log it.
 *
 * @phpstan-type SamsungProvisionType array{data: string, interval?: string}
 */
class SamsungProvision
{
    /**
     * @param string      $data     elements completing the provisioning (max 512 chars), see Samsung's Access Integration Guide
     * @param string|null $interval update interval for dynamic provisioning, in milliseconds (max 16 chars)
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $data,
        public ?string $interval = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['data' => '***', 'interval' => $this->interval];
    }
}
