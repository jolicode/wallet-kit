<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\GiftCard;

use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardClass;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MerchantLocation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ValueAddedModuleData;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type GiftCardClassType from GiftCardClass
 */
class GiftCardClassNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param GiftCardClass        $object
     * @param array<string, mixed> $context
     *
     * @return GiftCardClassType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'id' => $object->id,
            'issuerName' => $object->issuerName,
            'reviewStatus' => GoogleEnumValue::value($object->reviewStatus),
        ];

        if (null !== $object->merchantName) {
            $data['merchantName'] = $object->merchantName;
        }

        if (null !== $object->programLogo) {
            $data['programLogo'] = $this->normalizer->normalize($object->programLogo, $format, $context);
        }

        if (null !== $object->wideProgramLogo) {
            $data['wideProgramLogo'] = $this->normalizer->normalize($object->wideProgramLogo, $format, $context);
        }

        if (null !== $object->pinLabel) {
            $data['pinLabel'] = $object->pinLabel;
        }

        if (null !== $object->eventNumberLabel) {
            $data['eventNumberLabel'] = $object->eventNumberLabel;
        }

        if (null !== $object->allowBarcodeRedemption) {
            $data['allowBarcodeRedemption'] = $object->allowBarcodeRedemption;
        }

        if (null !== $object->localizedMerchantName) {
            $data['localizedMerchantName'] = $this->normalizer->normalize($object->localizedMerchantName, $format, $context);
        }

        if (null !== $object->localizedPinLabel) {
            $data['localizedPinLabel'] = $this->normalizer->normalize($object->localizedPinLabel, $format, $context);
        }

        if (null !== $object->localizedEventNumberLabel) {
            $data['localizedEventNumberLabel'] = $this->normalizer->normalize($object->localizedEventNumberLabel, $format, $context);
        }

        if (null !== $object->cardNumberLabel) {
            $data['cardNumberLabel'] = $object->cardNumberLabel;
        }

        if (null !== $object->localizedCardNumberLabel) {
            $data['localizedCardNumberLabel'] = $this->normalizer->normalize($object->localizedCardNumberLabel, $format, $context);
        }

        if (null !== $object->hexBackgroundColor) {
            $data['hexBackgroundColor'] = $object->hexBackgroundColor->hex();
        }

        if (null !== $object->localizedIssuerName) {
            $data['localizedIssuerName'] = $this->normalizer->normalize($object->localizedIssuerName, $format, $context);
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
            $messages = [];
            foreach ($object->messages as $message) {
                $messages[] = $this->normalizer->normalize($message, $format, $context);
            }
            $data['messages'] = $messages;
        }

        if (null !== $object->imageModulesData) {
            $imageModulesData = [];
            foreach ($object->imageModulesData as $imageModuleData) {
                $imageModulesData[] = $this->normalizer->normalize($imageModuleData, $format, $context);
            }
            $data['imageModulesData'] = $imageModulesData;
        }

        if (null !== $object->textModulesData) {
            $textModulesData = [];
            foreach ($object->textModulesData as $textModuleData) {
                $textModulesData[] = $this->normalizer->normalize($textModuleData, $format, $context);
            }
            $data['textModulesData'] = $textModulesData;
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
        return $data instanceof GiftCardClass;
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
        return [GiftCardClass::class => true];
    }
}
