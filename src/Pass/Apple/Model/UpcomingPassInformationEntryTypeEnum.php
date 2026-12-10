<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * @phpstan-type UpcomingPassInformationEntryTypeValue 'event'
 */
enum UpcomingPassInformationEntryTypeEnum: string
{
    case EVENT = 'event';
}
