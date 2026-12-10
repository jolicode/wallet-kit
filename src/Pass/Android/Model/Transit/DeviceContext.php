<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Transit;

/**
 * @phpstan-type DeviceContextType array{deviceToken?: string}
 */
class DeviceContext
{
    public function __construct(
        public ?string $deviceToken = null,
    ) {
    }
}
