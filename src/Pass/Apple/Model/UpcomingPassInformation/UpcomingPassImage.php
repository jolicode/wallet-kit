<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation;

/**
 * Apple `UpcomingPassInformationEntryType.Image`.
 *
 * @phpstan-import-type UpcomingPassImageUrlEntryType from UpcomingPassImageUrlEntry
 *
 * @phpstan-type UpcomingPassImageType array{
 *     URLs?: list<UpcomingPassImageUrlEntryType>,
 *     reuseExisting?: bool,
 * }
 */
class UpcomingPassImage
{
    /**
     * @param UpcomingPassImageUrlEntry[] $urls
     */
    public function __construct(
        public array $urls = [],
        public ?bool $reuseExisting = null,
    ) {
    }
}
