<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\DigitalKey;

use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type DigitalKeyAttributesType from DigitalKeyAttributes
 */
class DigitalKeyAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param DigitalKeyAttributes $object
     * @param array<string, mixed> $context
     *
     * @return DigitalKeyAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'issueDate' => $object->issueDate,
            'providerName' => $object->providerName,
            'csInfo' => $object->csInfo,
        ];

        if (null !== $object->holderName) {
            $data['holderName'] = $object->holderName;
        }

        if (null !== $object->userGroup) {
            $data['userGroup'] = $object->userGroup;
        }

        if (null !== $object->identifier) {
            $data['identifier'] = $object->identifier;
        }

        if (null !== $object->keyId) {
            $data['keyId'] = $object->keyId;
        }

        if (null !== $object->keyStatus) {
            $data['keyStatus'] = $object->keyStatus;
        }

        if (null !== $object->keyInfo) {
            $data['keyInfo'] = $object->keyInfo;
        }

        if (null !== $object->expiry) {
            $data['expiry'] = $object->expiry;
        }

        if (null !== $object->address) {
            $data['address'] = $object->address;
        }

        if (null !== $object->issuerName) {
            $data['issuerName'] = $object->issuerName;
        }

        if (null !== $object->extraInfo) {
            $data['extraInfo'] = $object->extraInfo;
        }

        if (null !== $object->noticeDesc) {
            $data['noticeDesc'] = $object->noticeDesc;
        }

        if (null !== $object->appLinkLogo) {
            $data['appLinkLogo'] = $object->appLinkLogo;
        }

        if (null !== $object->appLinkName) {
            $data['appLinkName'] = $object->appLinkName;
        }

        if (null !== $object->appLinkData) {
            $data['appLinkData'] = $object->appLinkData;
        }

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = SamsungFlatKeys::locations($locations);
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
        }

        if (null !== $object->logoText) {
            $data['logoText'] = $object->logoText;
        }

        if (null !== $object->coverImage) {
            $data['coverImage'] = $object->coverImage;
        }

        if (null !== $object->bgImage) {
            $data['bgImage'] = $object->bgImage;
        }

        if (null !== $object->bgColor) {
            $data['bgColor'] = $object->bgColor->hex();
        }

        if (null !== $object->fontColor) {
            $data['fontColor'] = $object->fontColor->value;
        }

        if (null !== $object->blinkColor) {
            $data['blinkColor'] = $object->blinkColor->hex();
        }

        if (null !== $object->privacyMode) {
            $data['privacyModeYn'] = $object->privacyMode ? 'Y' : 'N';
        }

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->authentication) {
            $data['authentication'] = $object->authentication;
        }

        if (null !== $object->barcode) {
            $data += SamsungFlatKeys::prefix('barcode', $this->normalizer->normalize($object->barcode, $format, $context));
        }

        if (null !== $object->provision) {
            $data += SamsungFlatKeys::prefix('provision', $this->normalizer->normalize($object->provision, $format, $context));
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DigitalKeyAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [DigitalKeyAttributes::class => true];
    }
}
