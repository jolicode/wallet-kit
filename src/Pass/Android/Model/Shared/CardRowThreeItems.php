<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type TemplateItemType from TemplateItem
 *
 * @phpstan-type CardRowThreeItemsType array{startItem?: TemplateItemType, middleItem?: TemplateItemType, endItem?: TemplateItemType}
 */
class CardRowThreeItems
{
    public function __construct(
        public ?TemplateItem $startItem = null,
        public ?TemplateItem $middleItem = null,
        public ?TemplateItem $endItem = null,
    ) {
    }
}
