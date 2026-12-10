<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType;

/**
 * @phpstan-type EventDateInfoType array{date?: string, ignoreTimeComponents?: bool, timeZone?: string, unannounced?: bool, undetermined?: bool}
 */
class EventDateInfo
{
    /**
     * @param string|null $date     ISO 8601 date
     * @param string|null $timeZone time zone database identifier, e.g. "Europe/Paris"
     */
    public function __construct(
        public ?string $date = null,
        public ?bool $ignoreTimeComponents = null,
        public ?string $timeZone = null,
        public ?bool $unannounced = null,
        public ?bool $undetermined = null,
    ) {
    }
}
