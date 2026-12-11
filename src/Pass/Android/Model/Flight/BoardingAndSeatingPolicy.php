<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Flight;

/**
 * @phpstan-import-type BoardingPolicy from BoardingPolicyEnum
 * @phpstan-import-type SeatClassPolicy from SeatClassPolicyEnum
 *
 * @phpstan-type BoardingAndSeatingPolicyType array{boardingPolicy?: BoardingPolicy, seatClassPolicy?: SeatClassPolicy}
 */
class BoardingAndSeatingPolicy
{
    public function __construct(
        public BoardingPolicyEnum|string|null $boardingPolicy = null,
        public SeatClassPolicyEnum|string|null $seatClassPolicy = null,
    ) {
    }
}
