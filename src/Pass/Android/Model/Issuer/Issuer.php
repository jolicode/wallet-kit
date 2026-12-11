<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;

/**
 * Google Wallet issuer account (body of the issuer.insert / issuer.update endpoints).
 *
 * @phpstan-import-type IssuerContactInfoType from IssuerContactInfo
 * @phpstan-import-type SmartTapMerchantDataType from SmartTapMerchantData
 * @phpstan-import-type CallbackOptionsType from CallbackOptions
 *
 * @phpstan-type IssuerType array{issuerId?: string, name?: string, homepageUrl?: string, contactInfo?: IssuerContactInfoType, smartTapMerchantData?: SmartTapMerchantDataType, callbackOptions?: CallbackOptionsType}
 */
class Issuer
{
    public function __construct(
        public ?string $issuerId = null,
        public ?string $name = null,
        public ?string $homepageUrl = null,
        public ?IssuerContactInfo $contactInfo = null,
        public ?SmartTapMerchantData $smartTapMerchantData = null,
        public ?CallbackOptions $callbackOptions = null,
    ) {
    }
}
