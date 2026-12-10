<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type DetailsItemInfoType from DetailsItemInfo
 *
 * @phpstan-type DetailsTemplateOverrideType array{detailsItemInfos?: list<DetailsItemInfoType>}
 */
class DetailsTemplateOverride
{
    /**
     * @param list<DetailsItemInfo>|null $detailsItemInfos
     */
    public function __construct(
        public ?array $detailsItemInfos = null,
    ) {
    }
}
