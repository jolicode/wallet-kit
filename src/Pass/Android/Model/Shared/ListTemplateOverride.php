<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type FirstRowOptionType from FirstRowOption
 * @phpstan-import-type FieldSelectorType from FieldSelector
 *
 * @phpstan-type ListTemplateOverrideType array{firstRowOption?: FirstRowOptionType, secondRowOption?: FieldSelectorType}
 */
class ListTemplateOverride
{
    public function __construct(
        public ?FirstRowOption $firstRowOption = null,
        public ?FieldSelector $secondRowOption = null,
    ) {
    }
}
