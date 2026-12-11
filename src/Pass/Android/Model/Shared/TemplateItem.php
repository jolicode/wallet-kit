<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type FieldSelectorType from FieldSelector
 * @phpstan-import-type PredefinedItem from PredefinedItemEnum
 *
 * @phpstan-type TemplateItemType array{firstValue?: FieldSelectorType, secondValue?: FieldSelectorType, predefinedItem?: PredefinedItem}
 */
class TemplateItem
{
    public function __construct(
        public ?FieldSelector $firstValue = null,
        public ?FieldSelector $secondValue = null,
        public PredefinedItemEnum|string|null $predefinedItem = null,
    ) {
    }
}
