<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation;

/**
 * @phpstan-import-type UpcomingPassImageType from UpcomingPassImage
 *
 * @phpstan-type UpcomingPassImagesType array{
 *     headerImage?: UpcomingPassImageType,
 *     venueMap?: UpcomingPassImageType,
 * }
 */
class UpcomingPassImages
{
    public function __construct(
        public ?UpcomingPassImage $headerImage = null,
        public ?UpcomingPassImage $venueMap = null,
    ) {
    }
}
