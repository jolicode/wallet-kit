<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Loyalty;

use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;

/**
 * @phpstan-import-type UriType from Uri
 * @phpstan-import-type SharedDataType from SharedDataTypeEnum
 *
 * @phpstan-type DiscoverableProgramMerchantSignupInfoType array{signupWebsite?: UriType, signupSharedDatas?: list<SharedDataType>}
 */
class DiscoverableProgramMerchantSignupInfo
{
    /**
     * @param list<SharedDataTypeEnum|string>|null $signupSharedDatas
     */
    public function __construct(
        public ?Uri $signupWebsite = null,
        public ?array $signupSharedDatas = null,
    ) {
    }
}
