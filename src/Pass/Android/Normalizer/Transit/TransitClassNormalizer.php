<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Transit;

use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MerchantLocation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ValueAddedModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type TransitClassType from TransitClass
 */
class TransitClassNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param TransitClass         $object
     * @param array<string, mixed> $context
     *
     * @return TransitClassType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'id' => $object->id,
            'issuerName' => $object->issuerName,
            'reviewStatus' => GoogleEnumValue::value($object->reviewStatus),
            'transitType' => GoogleEnumValue::value($object->transitType),
        ];

        if (null !== $object->localizedIssuerName) {
            $data['localizedIssuerName'] = $this->normalizer->normalize($object->localizedIssuerName, $format, $context);
        }

        if (null !== $object->transitOperatorName) {
            $data['transitOperatorName'] = $this->normalizer->normalize($object->transitOperatorName, $format, $context);
        }

        if (null !== $object->logo) {
            $data['logo'] = $this->normalizer->normalize($object->logo, $format, $context);
        }

        if (null !== $object->wideLogo) {
            $data['wideLogo'] = $this->normalizer->normalize($object->wideLogo, $format, $context);
        }

        if (null !== $object->hexBackgroundColor) {
            $data['hexBackgroundColor'] = $object->hexBackgroundColor->hex();
        }

        if (null !== $object->countryCode) {
            $data['countryCode'] = $object->countryCode;
        }

        if (null !== $object->heroImage) {
            $data['heroImage'] = $this->normalizer->normalize($object->heroImage, $format, $context);
        }

        if (null !== $object->enableSmartTap) {
            $data['enableSmartTap'] = $object->enableSmartTap;
        }

        if (null !== $object->redemptionIssuers) {
            $data['redemptionIssuers'] = $object->redemptionIssuers;
        }

        if (null !== $object->multipleDevicesAndHoldersAllowedStatus) {
            $data['multipleDevicesAndHoldersAllowedStatus'] = GoogleEnumValue::value($object->multipleDevicesAndHoldersAllowedStatus);
        }

        if (null !== $object->callbackOptions) {
            $data['callbackOptions'] = $this->normalizer->normalize($object->callbackOptions, $format, $context);
        }

        if (null !== $object->securityAnimation) {
            $data['securityAnimation'] = $this->normalizer->normalize($object->securityAnimation, $format, $context);
        }

        if (null !== $object->viewUnlockRequirement) {
            $data['viewUnlockRequirement'] = GoogleEnumValue::value($object->viewUnlockRequirement);
        }

        if (null !== $object->messages) {
            $normalized = [];
            foreach ($object->messages as $message) {
                $normalized[] = $this->normalizer->normalize($message, $format, $context);
            }
            $data['messages'] = $normalized;
        }

        if (null !== $object->imageModulesData) {
            $normalized = [];
            foreach ($object->imageModulesData as $imageModuleData) {
                $normalized[] = $this->normalizer->normalize($imageModuleData, $format, $context);
            }
            $data['imageModulesData'] = $normalized;
        }

        if (null !== $object->textModulesData) {
            $normalized = [];
            foreach ($object->textModulesData as $textModuleData) {
                $normalized[] = $this->normalizer->normalize($textModuleData, $format, $context);
            }
            $data['textModulesData'] = $normalized;
        }

        if (null !== $object->linksModuleData) {
            $data['linksModuleData'] = $this->normalizer->normalize($object->linksModuleData, $format, $context);
        }

        if (null !== $object->homepageUri) {
            $data['homepageUri'] = $this->normalizer->normalize($object->homepageUri, $format, $context);
        }

        if (null !== $object->appLinkData) {
            $data['appLinkData'] = $this->normalizer->normalize($object->appLinkData, $format, $context);
        }

        if (null !== $object->enableSingleLegItinerary) {
            $data['enableSingleLegItinerary'] = $object->enableSingleLegItinerary;
        }

        if (null !== $object->languageOverride) {
            $data['languageOverride'] = $object->languageOverride;
        }

        if (null !== $object->merchantLocations) {
            $merchantLocations = [];
            foreach ($object->merchantLocations as $merchantLocation) {
                $merchantLocations[] = $this->normalizer->normalize($merchantLocation, $format, $context);
            }
            $data['merchantLocations'] = $merchantLocations;
        }

        if (null !== $object->valueAddedModuleData) {
            $valueAddedModuleData = [];
            foreach ($object->valueAddedModuleData as $valueAddedModuleDatum) {
                $valueAddedModuleData[] = $this->normalizer->normalize($valueAddedModuleDatum, $format, $context);
            }
            $data['valueAddedModuleData'] = $valueAddedModuleData;
        }

        if (null !== $object->notifyPreference) {
            $data['notifyPreference'] = GoogleEnumValue::value($object->notifyPreference);
        }

        if (null !== $object->review) {
            $data['review'] = $this->normalizer->normalize($object->review, $format, $context);
        }

        if (null !== $object->customCarriageLabel) {
            $data['customCarriageLabel'] = $this->normalizer->normalize($object->customCarriageLabel, $format, $context);
        }

        if (null !== $object->customCoachLabel) {
            $data['customCoachLabel'] = $this->normalizer->normalize($object->customCoachLabel, $format, $context);
        }

        if (null !== $object->customConcessionCategoryLabel) {
            $data['customConcessionCategoryLabel'] = $this->normalizer->normalize($object->customConcessionCategoryLabel, $format, $context);
        }

        if (null !== $object->customConfirmationCodeLabel) {
            $data['customConfirmationCodeLabel'] = $this->normalizer->normalize($object->customConfirmationCodeLabel, $format, $context);
        }

        if (null !== $object->customDiscountMessageLabel) {
            $data['customDiscountMessageLabel'] = $this->normalizer->normalize($object->customDiscountMessageLabel, $format, $context);
        }

        if (null !== $object->customFareClassLabel) {
            $data['customFareClassLabel'] = $this->normalizer->normalize($object->customFareClassLabel, $format, $context);
        }

        if (null !== $object->customFareNameLabel) {
            $data['customFareNameLabel'] = $this->normalizer->normalize($object->customFareNameLabel, $format, $context);
        }

        if (null !== $object->customOtherRestrictionsLabel) {
            $data['customOtherRestrictionsLabel'] = $this->normalizer->normalize($object->customOtherRestrictionsLabel, $format, $context);
        }

        if (null !== $object->customPlatformLabel) {
            $data['customPlatformLabel'] = $this->normalizer->normalize($object->customPlatformLabel, $format, $context);
        }

        if (null !== $object->customPurchaseFaceValueLabel) {
            $data['customPurchaseFaceValueLabel'] = $this->normalizer->normalize($object->customPurchaseFaceValueLabel, $format, $context);
        }

        if (null !== $object->customPurchasePriceLabel) {
            $data['customPurchasePriceLabel'] = $this->normalizer->normalize($object->customPurchasePriceLabel, $format, $context);
        }

        if (null !== $object->customPurchaseReceiptNumberLabel) {
            $data['customPurchaseReceiptNumberLabel'] = $this->normalizer->normalize($object->customPurchaseReceiptNumberLabel, $format, $context);
        }

        if (null !== $object->customRouteRestrictionsDetailsLabel) {
            $data['customRouteRestrictionsDetailsLabel'] = $this->normalizer->normalize($object->customRouteRestrictionsDetailsLabel, $format, $context);
        }

        if (null !== $object->customRouteRestrictionsLabel) {
            $data['customRouteRestrictionsLabel'] = $this->normalizer->normalize($object->customRouteRestrictionsLabel, $format, $context);
        }

        if (null !== $object->customSeatLabel) {
            $data['customSeatLabel'] = $this->normalizer->normalize($object->customSeatLabel, $format, $context);
        }

        if (null !== $object->customTicketNumberLabel) {
            $data['customTicketNumberLabel'] = $this->normalizer->normalize($object->customTicketNumberLabel, $format, $context);
        }

        if (null !== $object->customTimeRestrictionsLabel) {
            $data['customTimeRestrictionsLabel'] = $this->normalizer->normalize($object->customTimeRestrictionsLabel, $format, $context);
        }

        if (null !== $object->customTransitTerminusNameLabel) {
            $data['customTransitTerminusNameLabel'] = $this->normalizer->normalize($object->customTransitTerminusNameLabel, $format, $context);
        }

        if (null !== $object->customZoneLabel) {
            $data['customZoneLabel'] = $this->normalizer->normalize($object->customZoneLabel, $format, $context);
        }

        if (null !== $object->watermark) {
            $data['watermark'] = $this->normalizer->normalize($object->watermark, $format, $context);
        }

        if (null !== $object->activationOptions) {
            $data['activationOptions'] = $this->normalizer->normalize($object->activationOptions, $format, $context);
        }

        if (null !== $object->classTemplateInfo) {
            $data['classTemplateInfo'] = $this->normalizer->normalize($object->classTemplateInfo, $format, $context);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof TransitClass;
    }

    /** @return array<string, class-string> */
    protected function denormalizationListTypes(): array
    {
        return [
            'messages' => Message::class,
            'imageModulesData' => ImageModuleData::class,
            'textModulesData' => TextModuleData::class,
            'merchantLocations' => MerchantLocation::class,
            'valueAddedModuleData' => ValueAddedModuleData::class,
        ];
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [TransitClass::class => true];
    }
}
