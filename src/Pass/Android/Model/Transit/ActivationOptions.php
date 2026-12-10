<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Transit;

/**
 * @phpstan-type ActivationOptionsType array{activationUrl?: string, allowReactivation?: bool}
 */
class ActivationOptions
{
    public function __construct(
        public ?string $activationUrl = null,
        public ?bool $allowReactivation = null,
    ) {
    }
}
