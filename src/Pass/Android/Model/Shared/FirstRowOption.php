<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type TransitOption from TransitOptionEnum
 * @phpstan-import-type FieldSelectorType from FieldSelector
 *
 * @phpstan-type FirstRowOptionType array{transitOption?: TransitOption, fieldOption?: FieldSelectorType}
 */
class FirstRowOption
{
    public function __construct(
        public TransitOptionEnum|string|null $transitOption = null,
        public ?FieldSelector $fieldOption = null,
    ) {
    }
}
