<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * Smart Tap interaction (body of the smarttap.insert endpoint).
 *
 * @phpstan-import-type IssuerToUserInfoType from IssuerToUserInfo
 *
 * @phpstan-type SmartTapType array{id?: string, merchantId?: string, infos?: list<IssuerToUserInfoType>}
 */
class SmartTap
{
    /**
     * @param list<IssuerToUserInfo>|null $infos
     */
    public function __construct(
        public ?string $id = null,
        public ?string $merchantId = null,
        public ?array $infos = null,
    ) {
    }
}
