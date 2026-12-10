<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

/**
 * Wallet card template, as managed by the Partner "Template Management" API
 * ("ctemplate" token payload). Distinct from Card, which models per-user card data.
 *
 * Partner ID ("prtnrId") and, on update, the template "cardId" are injected at
 * serialization time by the client.
 *
 * Boolean "…Yn" flags are serialized as Samsung's 'Y' / 'N' strings.
 *
 * @phpstan-import-type CardType from CardTypeEnum
 * @phpstan-import-type CardSubType from CardSubTypeEnum
 *
 * @phpstan-type CardTemplateType array{
 *     prtnrId?: string,
 *     cardId?: string,
 *     templateRefId: string,
 *     title: string,
 *     countryCode?: string,
 *     cardType?: CardType,
 *     subType?: CardSubType,
 *     designType?: string,
 *     desc?: string,
 *     category?: string,
 *     appLogoImg?: string,
 *     prtnrAppPckgName?: string,
 *     saveInServerYn?: 'Y'|'N',
 *     noNetworkSupportYn?: 'Y'|'N',
 *     shareButtonExposureYN?: 'Y'|'N',
 *     privacyModeYn?: 'Y'|'N',
 *     preventCaptureYn?: 'Y'|'N',
 *     testingModeOff?: 'Y'|'N',
 * }
 * @phpstan-type CardTemplateEnvelopeType array{cardTemplate: CardTemplateType}
 *
 * @see https://developer.samsung.com/wallet/api_new/purposes/guidelines.html
 */
class CardTemplate
{
    /**
     * @param string               $templateRefId  partner template ID (19 digits max)
     * @param string|null          $countryCode    headquarters ISO-3166-1 alpha-2 code, required on creation
     * @param CardTypeEnum|null    $cardType       required on creation
     * @param CardSubTypeEnum|null $subType        required on creation
     * @param bool|null            $testingModeOff only available when updating templates
     */
    public function __construct(
        public string $templateRefId,
        public string $title,
        public ?string $countryCode = null,
        public ?CardTypeEnum $cardType = null,
        public ?CardSubTypeEnum $subType = null,
        public ?string $designType = null,
        public ?string $desc = null,
        public ?string $category = null,
        public ?string $appLogoImg = null,
        public ?string $prtnrAppPckgName = null,
        public ?bool $saveInServerYn = null,
        public ?bool $noNetworkSupportYn = null,
        public ?bool $shareButtonExposureYN = null,
        public ?bool $privacyModeYn = null,
        public ?bool $preventCaptureYn = null,
        public ?bool $testingModeOff = null,
    ) {
    }
}
