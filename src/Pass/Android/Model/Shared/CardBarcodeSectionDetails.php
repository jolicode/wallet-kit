<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type BarcodeSectionDetailType from BarcodeSectionDetail
 *
 * @phpstan-type CardBarcodeSectionDetailsType array{firstTopDetail?: BarcodeSectionDetailType, firstBottomDetail?: BarcodeSectionDetailType, secondTopDetail?: BarcodeSectionDetailType}
 */
class CardBarcodeSectionDetails
{
    public function __construct(
        public ?BarcodeSectionDetail $firstTopDetail = null,
        public ?BarcodeSectionDetail $firstBottomDetail = null,
        public ?BarcodeSectionDetail $secondTopDetail = null,
    ) {
    }
}
