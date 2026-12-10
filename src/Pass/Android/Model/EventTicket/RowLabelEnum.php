<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

/**
 * @phpstan-type RowLabel 'ROW_LABEL_UNSPECIFIED'|'ROW'
 */
enum RowLabelEnum: string
{
    case UNSPECIFIED = 'ROW_LABEL_UNSPECIFIED';
    case ROW = 'ROW';
}
