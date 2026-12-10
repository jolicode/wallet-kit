<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type CardBarcodeSectionDetailsType from CardBarcodeSectionDetails
 * @phpstan-import-type CardTemplateOverrideType from CardTemplateOverride
 * @phpstan-import-type DetailsTemplateOverrideType from DetailsTemplateOverride
 * @phpstan-import-type ListTemplateOverrideType from ListTemplateOverride
 *
 * @phpstan-type ClassTemplateInfoType array{cardBarcodeSectionDetails?: CardBarcodeSectionDetailsType, cardTemplateOverride?: CardTemplateOverrideType, detailsTemplateOverride?: DetailsTemplateOverrideType, listTemplateOverride?: ListTemplateOverrideType}
 */
class ClassTemplateInfo
{
    public function __construct(
        public ?CardBarcodeSectionDetails $cardBarcodeSectionDetails = null,
        public ?CardTemplateOverride $cardTemplateOverride = null,
        public ?DetailsTemplateOverride $detailsTemplateOverride = null,
        public ?ListTemplateOverride $listTemplateOverride = null,
    ) {
    }
}
