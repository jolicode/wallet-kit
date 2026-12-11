<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type RotatingBarcodeTotpDetailsTotpParametersType from RotatingBarcodeTotpDetailsTotpParameters
 * @phpstan-import-type TotpAlgorithm from TotpAlgorithmEnum
 *
 * @phpstan-type RotatingBarcodeTotpDetailsType array{parameters?: list<RotatingBarcodeTotpDetailsTotpParametersType>, periodMillis?: string, algorithm?: TotpAlgorithm}
 */
class RotatingBarcodeTotpDetails
{
    /**
     * @param list<RotatingBarcodeTotpDetailsTotpParameters>|null $parameters
     */
    public function __construct(
        public ?array $parameters = null,
        public ?string $periodMillis = null,
        public TotpAlgorithmEnum|string|null $algorithm = null,
    ) {
    }
}
