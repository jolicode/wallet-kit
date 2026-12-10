<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

/**
 * @phpstan-type DoorsOpenLabel 'DOORS_OPEN_LABEL_UNSPECIFIED'|'DOORS_OPEN'|'GATES_OPEN'
 */
enum DoorsOpenLabelEnum: string
{
    case UNSPECIFIED = 'DOORS_OPEN_LABEL_UNSPECIFIED';
    case DOORS_OPEN = 'DOORS_OPEN';
    case GATES_OPEN = 'GATES_OPEN';
}
