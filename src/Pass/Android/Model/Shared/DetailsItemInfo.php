<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type TemplateItemType from TemplateItem
 *
 * @phpstan-type DetailsItemInfoType array{item?: TemplateItemType}
 */
class DetailsItemInfo
{
    public function __construct(
        public ?TemplateItem $item = null,
    ) {
    }
}
