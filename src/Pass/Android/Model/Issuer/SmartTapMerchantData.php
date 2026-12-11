<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * @phpstan-import-type AuthenticationKeyType from AuthenticationKey
 *
 * @phpstan-type SmartTapMerchantDataType array{smartTapMerchantId?: string, authenticationKeys?: list<AuthenticationKeyType>}
 */
class SmartTapMerchantData
{
    /**
     * @param list<AuthenticationKey>|null $authenticationKeys
     */
    public function __construct(
        public ?string $smartTapMerchantId = null,
        public ?array $authenticationKeys = null,
    ) {
    }
}
