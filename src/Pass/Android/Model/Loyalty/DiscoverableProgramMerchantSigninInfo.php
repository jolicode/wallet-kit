<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Loyalty;

use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;

/**
 * @phpstan-import-type UriType from Uri
 *
 * @phpstan-type DiscoverableProgramMerchantSigninInfoType array{signinWebsite?: UriType}
 */
class DiscoverableProgramMerchantSigninInfo
{
    public function __construct(
        public ?Uri $signinWebsite = null,
    ) {
    }
}
