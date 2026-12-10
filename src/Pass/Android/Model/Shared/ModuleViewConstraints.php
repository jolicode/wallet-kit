<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type TimeIntervalType from TimeInterval
 *
 * @phpstan-type ModuleViewConstraintsType array{displayInterval?: TimeIntervalType}
 */
class ModuleViewConstraints
{
    public function __construct(
        public ?TimeInterval $displayInterval = null,
    ) {
    }
}
