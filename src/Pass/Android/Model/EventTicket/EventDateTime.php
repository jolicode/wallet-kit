<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;

/**
 * Event dates as ISO 8601 extended date/time strings (with or without offset).
 *
 * @phpstan-import-type LocalizedStringType from LocalizedString
 * @phpstan-import-type DoorsOpenLabel from DoorsOpenLabelEnum
 *
 * @phpstan-type EventDateTimeType array{start?: string, end?: string, doorsOpen?: string, doorsOpenLabel?: DoorsOpenLabel, customDoorsOpenLabel?: LocalizedStringType}
 */
class EventDateTime
{
    public function __construct(
        public ?string $start = null,
        public ?string $end = null,
        public ?string $doorsOpen = null,
        public DoorsOpenLabelEnum|string|null $doorsOpenLabel = null,
        public ?LocalizedString $customDoorsOpenLabel = null,
    ) {
    }
}
