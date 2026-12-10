<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType;

use Jolicode\WalletKit\Common\Color;

/**
 * @phpstan-type SeatType array{seatDescription?: string, seatIdentifier?: string, seatNumber?: string, seatRow?: string, seatSection?: string, seatType?: string, seatAisle?: string, seatLevel?: string, seatSectionColor?: string}
 */
class Seat
{
    public function __construct(
        public ?string $seatDescription = null,
        public ?string $seatIdentifier = null,
        public ?string $seatNumber = null,
        public ?string $seatRow = null,
        public ?string $seatSection = null,
        public ?string $seatType = null,
        public ?string $seatAisle = null,
        public ?string $seatLevel = null,
        public ?Color $seatSectionColor = null,
    ) {
    }
}
