<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-type MerchantLocationType array{latitude?: float, longitude?: float}
 */
class MerchantLocation
{
    public function __construct(
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {
    }
}
