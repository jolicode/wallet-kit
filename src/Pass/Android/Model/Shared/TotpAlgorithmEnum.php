<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-type TotpAlgorithm 'TOTP_ALGORITHM_UNSPECIFIED'|'TOTP_SHA1'
 */
enum TotpAlgorithmEnum: string
{
    case TOTP_ALGORITHM_UNSPECIFIED = 'TOTP_ALGORITHM_UNSPECIFIED';
    case TOTP_SHA1 = 'TOTP_SHA1';
}
