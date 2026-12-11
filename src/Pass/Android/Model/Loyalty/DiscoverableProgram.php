<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Loyalty;

/**
 * @phpstan-import-type DiscoverableProgramMerchantSignupInfoType from DiscoverableProgramMerchantSignupInfo
 * @phpstan-import-type DiscoverableProgramMerchantSigninInfoType from DiscoverableProgramMerchantSigninInfo
 * @phpstan-import-type DiscoverableProgramState from DiscoverableProgramStateEnum
 *
 * @phpstan-type DiscoverableProgramType array{merchantSignupInfo?: DiscoverableProgramMerchantSignupInfoType, merchantSigninInfo?: DiscoverableProgramMerchantSigninInfoType, state?: DiscoverableProgramState}
 */
class DiscoverableProgram
{
    public function __construct(
        public ?DiscoverableProgramMerchantSignupInfo $merchantSignupInfo = null,
        public ?DiscoverableProgramMerchantSigninInfo $merchantSigninInfo = null,
        public DiscoverableProgramStateEnum|string|null $state = null,
    ) {
    }
}
