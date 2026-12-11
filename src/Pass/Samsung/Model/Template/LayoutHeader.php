<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

class LayoutHeader
{
    /**
     * @param list<LayoutEntry> $entries
     */
    public function __construct(
        public HeaderPresetEnum $preset,
        public array $entries = [],
    ) {
    }
}
