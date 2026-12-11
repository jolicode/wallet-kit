<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

class LayoutPrimary
{
    /**
     * @param list<LayoutEntry> $entries
     */
    public function __construct(
        public PrimaryPresetEnum $preset,
        public array $entries = [],
        public ?bool $useBoardingTime = null,
    ) {
    }
}
