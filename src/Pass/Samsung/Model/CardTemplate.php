<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateLayout;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateStateEnum;

/**
 * Wallet card template, as managed by the Partner "Template Management" API
 * ("ctemplate" token payload). Distinct from Card, which models per-user card data.
 *
 * The partner is identified by the "x-smcs-partner-id" header and, on update, the
 * template is identified by the "cardId" path parameter: neither is part of the body.
 *
 * Boolean "…Yn" flags are serialized as Samsung's 'Y' / 'N' strings.
 *
 * @phpstan-import-type CardType from CardTypeEnum
 * @phpstan-import-type CardSubType from CardSubTypeEnum
 * @phpstan-import-type CardTemplateState from CardTemplateStateEnum
 * @phpstan-import-type CardTemplateLayoutType from CardTemplateLayout
 *
 * @phpstan-type CardTemplateType array{
 *     title?: string,
 *     countryCode?: string,
 *     cardType?: CardType,
 *     subType?: CardSubType,
 *     designType?: string,
 *     desc?: string,
 *     category?: string,
 *     appLogoImg?: string,
 *     prtnrAppPckgName?: string,
 *     prtnrCardData?: string,
 *     prtnrCardState?: string,
 *     state?: CardTemplateState,
 *     saveInServerYn?: 'Y'|'N',
 *     noNetworkSupportYn?: 'Y'|'N',
 *     shareButtonExposureYN?: 'Y'|'N',
 *     privacyModeYn?: 'Y'|'N',
 *     preventCaptureYn?: 'Y'|'N',
 *     testingModeOff?: 'Y'|'N',
 *     layout?: CardTemplateLayoutType,
 * }
 * @phpstan-type CardTemplateEnvelopeType array{cardTemplate: CardTemplateType}
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
 */
class CardTemplate
{
    /**
     * @param string|null                $title          required on creation
     * @param string|null                $countryCode    headquarters ISO-3166-1 alpha-2 code, required on creation
     * @param CardTypeEnum|null          $cardType       required on creation
     * @param CardSubTypeEnum|null       $subType        required on creation
     * @param string|null                $prtnrCardData  partner "Get Card Data" endpoint URL (max 1000 chars)
     * @param string|null                $prtnrCardState partner "Send Card State" endpoint URL (max 1000 chars)
     * @param CardTemplateStateEnum|null $state          template state, DRAFT by default on Samsung's side
     * @param bool|null                  $testingModeOff only available when updating templates
     */
    public function __construct(
        public ?string $title = null,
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
        public ?string $prtnrCardData = null,
        public ?string $prtnrCardState = null,
        public ?CardTemplateStateEnum $state = null,
        public ?CardTemplateLayout $layout = null,
    ) {
    }
}
