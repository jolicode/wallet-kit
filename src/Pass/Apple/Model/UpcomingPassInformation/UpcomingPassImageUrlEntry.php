<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation;

/**
 * Apple `UpcomingPassInformationEntryType.ImageURLEntry`.
 *
 * @phpstan-type UpcomingPassImageUrlEntryType array{
 *     URL: string,
 *     SHA256: string,
 *     scale?: float,
 *     size?: int,
 * }
 */
class UpcomingPassImageUrlEntry
{
    public function __construct(
        public string $url,
        public string $sha256,
        public ?float $scale = null,
        public ?int $size = null,
    ) {
    }
}
