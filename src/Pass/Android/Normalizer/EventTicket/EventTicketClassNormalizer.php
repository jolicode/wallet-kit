<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket;

use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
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
 * @phpstan-import-type EventTicketClassType from EventTicketClass
 */
class EventTicketClassNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param EventTicketClass     $object
     * @param array<string, mixed> $context
     *
     * @return EventTicketClassType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'id' => $object->id,
            'issuerName' => $object->issuerName,
            'eventName' => $this->normalizer->normalize($object->eventName, $format, $context),
            'reviewStatus' => GoogleEnumValue::value($object->reviewStatus),
        ];

        if (null !== $object->eventId) {
            $data['eventId'] = $object->eventId;
        }

        if (null !== $object->localizedIssuerName) {
            $data['localizedIssuerName'] = $this->normalizer->normalize($object->localizedIssuerName, $format, $context);
        }

        if (null !== $object->hexBackgroundColor) {
            $data['hexBackgroundColor'] = $object->hexBackgroundColor->hex();
        }

        if (null !== $object->countryCode) {
            $data['countryCode'] = $object->countryCode;
        }

        if (null !== $object->logo) {
            $data['logo'] = $this->normalizer->normalize($object->logo, $format, $context);
        }

        if (null !== $object->wideLogo) {
            $data['wideLogo'] = $this->normalizer->normalize($object->wideLogo, $format, $context);
        }

        if (null !== $object->heroImage) {
            $data['heroImage'] = $this->normalizer->normalize($object->heroImage, $format, $context);
        }

        if (null !== $object->venue) {
            $data['venue'] = $this->normalizer->normalize($object->venue, $format, $context);
        }

        if (null !== $object->dateTime) {
            $data['dateTime'] = $this->normalizer->normalize($object->dateTime, $format, $context);
        }

        if (null !== $object->finePrint) {
            $data['finePrint'] = $this->normalizer->normalize($object->finePrint, $format, $context);
        }

        if (null !== $object->confirmationCodeLabel) {
            $data['confirmationCodeLabel'] = GoogleEnumValue::value($object->confirmationCodeLabel);
        }

        if (null !== $object->customSeatLabel) {
            $data['customSeatLabel'] = $this->normalizer->normalize($object->customSeatLabel, $format, $context);
        }

        if (null !== $object->customRowLabel) {
            $data['customRowLabel'] = $this->normalizer->normalize($object->customRowLabel, $format, $context);
        }

        if (null !== $object->customSectionLabel) {
            $data['customSectionLabel'] = $this->normalizer->normalize($object->customSectionLabel, $format, $context);
        }

        if (null !== $object->customGateLabel) {
            $data['customGateLabel'] = $this->normalizer->normalize($object->customGateLabel, $format, $context);
        }

        if (null !== $object->customConfirmationCodeLabel) {
            $data['customConfirmationCodeLabel'] = $this->normalizer->normalize($object->customConfirmationCodeLabel, $format, $context);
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

        if (null !== $object->seatLabel) {
            $data['seatLabel'] = GoogleEnumValue::value($object->seatLabel);
        }

        if (null !== $object->rowLabel) {
            $data['rowLabel'] = GoogleEnumValue::value($object->rowLabel);
        }

        if (null !== $object->sectionLabel) {
            $data['sectionLabel'] = GoogleEnumValue::value($object->sectionLabel);
        }

        if (null !== $object->gateLabel) {
            $data['gateLabel'] = GoogleEnumValue::value($object->gateLabel);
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
        return $data instanceof EventTicketClass;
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
        return [EventTicketClass::class => true];
    }
}
