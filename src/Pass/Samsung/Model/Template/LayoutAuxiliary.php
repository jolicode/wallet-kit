<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

class LayoutAuxiliary
{
    /**
     * @param list<LayoutEntry> $entries
     */
    public function __construct(
        public ?AuxiliaryPresetEnum $preset = null,
        public array $entries = [],
    ) {
    }
}
