<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Clip;

use Jolicode\WalletKit\Pass\Samsung\Model\Clip\ClipAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type ClipAttributesType from ClipAttributes
 */
class ClipAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param ClipAttributes       $object
     * @param array<string, mixed> $context
     *
     * @return ClipAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
            'mainImg' => $object->mainImg,
            'providerName' => $object->providerName,
            'startDate' => $object->startDate,
            'startDate.zoneId' => $object->startDateZoneId,
            'noticeDesc' => $object->noticeDesc,
        ];

        if (null !== $object->subtitle) {
            $data['subtitle'] = $object->subtitle;
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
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

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->noNetworkSupport) {
            $data['noNetworkSupportYn'] = $object->noNetworkSupport ? 'Y' : 'N';
        }

        if (null !== $object->startDateUtcOffset) {
            $data['startDate.utcOffset'] = $object->startDateUtcOffset;
        }

        if (null !== $object->endDate) {
            $data['endDate'] = $object->endDate;
        }

        if (null !== $object->endDateUtcOffset) {
            $data['endDate.utcOffset'] = $object->endDateUtcOffset;
        }

        if (null !== $object->endDateZoneId) {
            $data['endDate.zoneId'] = $object->endDateZoneId;
        }

        if (null !== $object->country) {
            $data['country'] = $object->country;
        }

        if (null !== $object->city) {
            $data['city'] = $object->city;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ClipAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [ClipAttributes::class => true];
    }
}
