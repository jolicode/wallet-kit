<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Loyalty;

/**
 * @phpstan-type DiscoverableProgramState 'STATE_UNSPECIFIED'|'TRUSTED_TESTERS'|'LIVE'|'DISABLED'
 */
enum DiscoverableProgramStateEnum: string
{
    case UNSPECIFIED = 'STATE_UNSPECIFIED';
    case TRUSTED_TESTERS = 'TRUSTED_TESTERS';
    case LIVE = 'LIVE';
    case DISABLED = 'DISABLED';
}
