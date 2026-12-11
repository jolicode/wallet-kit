<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Transit;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Shared\AppLinkData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LinksModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MerchantLocation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MultipleDevicesAndHoldersAllowedStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\NotifyPreferenceEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Review;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ValueAddedModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ViewUnlockRequirementEnum;

/**
 * @phpstan-import-type ReviewStatus from ReviewStatusEnum
 * @phpstan-import-type TransitType from TransitTypeEnum
 * @phpstan-import-type LocalizedStringType from LocalizedString
 * @phpstan-import-type ImageType from Image
 * @phpstan-import-type MultipleDevicesAndHoldersAllowedStatus from MultipleDevicesAndHoldersAllowedStatusEnum
 * @phpstan-import-type CallbackOptionsType from CallbackOptions
 * @phpstan-import-type SecurityAnimationType from SecurityAnimation
 * @phpstan-import-type ViewUnlockRequirement from ViewUnlockRequirementEnum
 * @phpstan-import-type GoogleMessageType from Message
 * @phpstan-import-type ImageModuleDataType from ImageModuleData
 * @phpstan-import-type TextModuleDataType from TextModuleData
 * @phpstan-import-type LinksModuleDataType from LinksModuleData
 * @phpstan-import-type UriType from Uri
 * @phpstan-import-type AppLinkDataType from AppLinkData
 * @phpstan-import-type MerchantLocationType from MerchantLocation
 * @phpstan-import-type ValueAddedModuleDataType from ValueAddedModuleData
 * @phpstan-import-type NotifyPreference from NotifyPreferenceEnum
 * @phpstan-import-type ReviewType from Review
 * @phpstan-import-type ActivationOptionsType from ActivationOptions
 * @phpstan-import-type ClassTemplateInfoType from ClassTemplateInfo
 *
 * @phpstan-type TransitClassType array{id: string, issuerName: string, reviewStatus: ReviewStatus, transitType: TransitType, localizedIssuerName?: LocalizedStringType, transitOperatorName?: LocalizedStringType, logo?: ImageType, wideLogo?: ImageType, hexBackgroundColor?: string, countryCode?: string, heroImage?: ImageType, enableSmartTap?: bool, redemptionIssuers?: list<string>, multipleDevicesAndHoldersAllowedStatus?: MultipleDevicesAndHoldersAllowedStatus, callbackOptions?: CallbackOptionsType, securityAnimation?: SecurityAnimationType, viewUnlockRequirement?: ViewUnlockRequirement, messages?: list<GoogleMessageType>, imageModulesData?: list<ImageModuleDataType>, textModulesData?: list<TextModuleDataType>, linksModuleData?: LinksModuleDataType, homepageUri?: UriType, appLinkData?: AppLinkDataType, enableSingleLegItinerary?: bool, languageOverride?: string, merchantLocations?: list<MerchantLocationType>, valueAddedModuleData?: list<ValueAddedModuleDataType>, notifyPreference?: NotifyPreference, review?: ReviewType, customCarriageLabel?: LocalizedStringType, customCoachLabel?: LocalizedStringType, customConcessionCategoryLabel?: LocalizedStringType, customConfirmationCodeLabel?: LocalizedStringType, customDiscountMessageLabel?: LocalizedStringType, customFareClassLabel?: LocalizedStringType, customFareNameLabel?: LocalizedStringType, customOtherRestrictionsLabel?: LocalizedStringType, customPlatformLabel?: LocalizedStringType, customPurchaseFaceValueLabel?: LocalizedStringType, customPurchasePriceLabel?: LocalizedStringType, customPurchaseReceiptNumberLabel?: LocalizedStringType, customRouteRestrictionsDetailsLabel?: LocalizedStringType, customRouteRestrictionsLabel?: LocalizedStringType, customSeatLabel?: LocalizedStringType, customTicketNumberLabel?: LocalizedStringType, customTimeRestrictionsLabel?: LocalizedStringType, customTransitTerminusNameLabel?: LocalizedStringType, customZoneLabel?: LocalizedStringType, watermark?: ImageType, activationOptions?: ActivationOptionsType, classTemplateInfo?: ClassTemplateInfoType}
 */
class TransitClass
{
    /**
     * @param list<string>|null               $redemptionIssuers
     * @param list<Message>|null              $messages
     * @param list<ImageModuleData>|null      $imageModulesData
     * @param list<TextModuleData>|null       $textModulesData
     * @param list<MerchantLocation>|null     $merchantLocations
     * @param list<ValueAddedModuleData>|null $valueAddedModuleData
     */
    public function __construct(
        public string $id,
        public string $issuerName,
        public ReviewStatusEnum|string $reviewStatus,
        public TransitTypeEnum|string $transitType,
        public ?LocalizedString $localizedIssuerName = null,
        public ?LocalizedString $transitOperatorName = null,
        public ?Image $logo = null,
        public ?Image $wideLogo = null,
        public ?Color $hexBackgroundColor = null,
        public ?string $countryCode = null,
        public ?Image $heroImage = null,
        public ?bool $enableSmartTap = null,
        public ?array $redemptionIssuers = null,
        public MultipleDevicesAndHoldersAllowedStatusEnum|string|null $multipleDevicesAndHoldersAllowedStatus = null,
        public ?CallbackOptions $callbackOptions = null,
        public ?SecurityAnimation $securityAnimation = null,
        public ViewUnlockRequirementEnum|string|null $viewUnlockRequirement = null,
        public ?array $messages = null,
        public ?array $imageModulesData = null,
        public ?array $textModulesData = null,
        public ?LinksModuleData $linksModuleData = null,
        public ?Uri $homepageUri = null,
        public ?AppLinkData $appLinkData = null,
        public ?bool $enableSingleLegItinerary = null,
        public ?string $languageOverride = null,
        public ?array $merchantLocations = null,
        public ?array $valueAddedModuleData = null,
        public NotifyPreferenceEnum|string|null $notifyPreference = null,
        public ?Review $review = null,
        public ?LocalizedString $customCarriageLabel = null,
        public ?LocalizedString $customCoachLabel = null,
        public ?LocalizedString $customConcessionCategoryLabel = null,
        public ?LocalizedString $customConfirmationCodeLabel = null,
        public ?LocalizedString $customDiscountMessageLabel = null,
        public ?LocalizedString $customFareClassLabel = null,
        public ?LocalizedString $customFareNameLabel = null,
        public ?LocalizedString $customOtherRestrictionsLabel = null,
        public ?LocalizedString $customPlatformLabel = null,
        public ?LocalizedString $customPurchaseFaceValueLabel = null,
        public ?LocalizedString $customPurchasePriceLabel = null,
        public ?LocalizedString $customPurchaseReceiptNumberLabel = null,
        public ?LocalizedString $customRouteRestrictionsDetailsLabel = null,
        public ?LocalizedString $customRouteRestrictionsLabel = null,
        public ?LocalizedString $customSeatLabel = null,
        public ?LocalizedString $customTicketNumberLabel = null,
        public ?LocalizedString $customTimeRestrictionsLabel = null,
        public ?LocalizedString $customTransitTerminusNameLabel = null,
        public ?LocalizedString $customZoneLabel = null,
        public ?Image $watermark = null,
        public ?ActivationOptions $activationOptions = null,
        public ?ClassTemplateInfo $classTemplateInfo = null,
    ) {
    }
}
