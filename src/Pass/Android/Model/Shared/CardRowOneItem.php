<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type TemplateItemType from TemplateItem
 *
 * @phpstan-type CardRowOneItemType array{item?: TemplateItemType}
 */
class CardRowOneItem
{
    public function __construct(
        public ?TemplateItem $item = null,
    ) {
    }
}
