<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

/**
 * @phpstan-type SeatLabel 'SEAT_LABEL_UNSPECIFIED'|'SEAT'
 */
enum SeatLabelEnum: string
{
    case UNSPECIFIED = 'SEAT_LABEL_UNSPECIFIED';
    case SEAT = 'SEAT';
}
