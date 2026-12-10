<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation;

/**
 * @phpstan-type UpcomingPassDateInformationType array{
 *     date?: string,
 *     ignoreTimeComponents?: bool,
 *     isAllDay?: bool,
 *     isUnannounced?: bool,
 *     isUndetermined?: bool,
 *     timeZone?: string,
 * }
 */
class UpcomingPassDateInformation
{
    public function __construct(
        public ?string $date = null,
        public ?bool $ignoreTimeComponents = null,
        public ?bool $isAllDay = null,
        public ?bool $isUnannounced = null,
        public ?bool $isUndetermined = null,
        public ?string $timeZone = null,
    ) {
    }
}
