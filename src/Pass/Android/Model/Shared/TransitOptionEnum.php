<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-type TransitOption 'TRANSIT_OPTION_UNSPECIFIED'|'ORIGIN_AND_DESTINATION_NAMES'|'ORIGIN_AND_DESTINATION_CODES'|'ORIGIN_NAME'
 */
enum TransitOptionEnum: string
{
    case UNSPECIFIED = 'TRANSIT_OPTION_UNSPECIFIED';
    case ORIGIN_AND_DESTINATION_NAMES = 'ORIGIN_AND_DESTINATION_NAMES';
    case ORIGIN_AND_DESTINATION_CODES = 'ORIGIN_AND_DESTINATION_CODES';
    case ORIGIN_NAME = 'ORIGIN_NAME';
}
