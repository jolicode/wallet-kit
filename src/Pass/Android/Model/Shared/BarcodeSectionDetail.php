<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type FieldSelectorType from FieldSelector
 *
 * @phpstan-type BarcodeSectionDetailType array{fieldSelector?: FieldSelectorType}
 */
class BarcodeSectionDetail
{
    public function __construct(
        public ?FieldSelector $fieldSelector = null,
    ) {
    }
}
