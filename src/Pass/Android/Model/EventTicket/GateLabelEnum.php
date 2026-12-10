<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

/**
 * @phpstan-type GateLabel 'GATE_LABEL_UNSPECIFIED'|'GATE'|'DOOR'|'ENTRANCE'
 */
enum GateLabelEnum: string
{
    case UNSPECIFIED = 'GATE_LABEL_UNSPECIFIED';
    case GATE = 'GATE';
    case DOOR = 'DOOR';
    case ENTRANCE = 'ENTRANCE';
}
