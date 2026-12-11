<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * @phpstan-import-type SignUpInfoType from SignUpInfo
 *
 * @phpstan-type IssuerToUserInfoType array{action?: string, value?: string, signUpInfo?: SignUpInfoType, url?: string}
 */
class IssuerToUserInfo
{
    public function __construct(
        public IssuerToUserInfoActionEnum|string|null $action = null,
        public ?string $value = null,
        public ?SignUpInfo $signUpInfo = null,
        public ?string $url = null,
    ) {
    }
}
