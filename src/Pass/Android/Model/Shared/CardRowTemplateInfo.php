<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type CardRowOneItemType from CardRowOneItem
 * @phpstan-import-type CardRowTwoItemsType from CardRowTwoItems
 * @phpstan-import-type CardRowThreeItemsType from CardRowThreeItems
 *
 * @phpstan-type CardRowTemplateInfoType array{oneItem?: CardRowOneItemType, twoItems?: CardRowTwoItemsType, threeItems?: CardRowThreeItemsType}
 */
class CardRowTemplateInfo
{
    public function __construct(
        public ?CardRowOneItem $oneItem = null,
        public ?CardRowTwoItems $twoItems = null,
        public ?CardRowThreeItems $threeItems = null,
    ) {
    }
}
