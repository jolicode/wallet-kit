<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Generic;

use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type GenericAttributesType from GenericAttributes
 */
class GenericAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param GenericAttributes    $object
     * @param array<string, mixed> $context
     *
     * @return GenericAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'providerName' => $object->providerName,
            'startDate' => $object->startDate,
            'noticeDesc' => $object->noticeDesc,
        ];

        // App links are optional on generic cards: omit them rather than sending empty strings.
        foreach (['appLinkLogo', 'appLinkName', 'appLinkData'] as $key) {
            if ('' !== $object->{$key}) {
                $data[$key] = $object->{$key};
            }
        }

        if (null !== $object->mainImg) {
            $data['mainImg'] = $object->mainImg;
        }

        if (null !== $object->subtitle) {
            $data['subtitle'] = $object->subtitle;
        }

        if (null !== $object->eventId) {
            $data['eventId'] = $object->eventId;
        }

        if (null !== $object->groupingId) {
            $data['groupingId'] = $object->groupingId;
        }

        if (null !== $object->endDate) {
            $data['endDate'] = $object->endDate;
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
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

        if (null !== $object->serial1) {
            $data += SamsungFlatKeys::prefix('serial1', $this->normalizer->normalize($object->serial1, $format, $context));
        }

        if (null !== $object->serial2) {
            $data += SamsungFlatKeys::prefix('serial2', $this->normalizer->normalize($object->serial2, $format, $context));
        }

        if (null !== $object->csInfo) {
            $data['csInfo'] = $object->csInfo;
        }

        if (null !== $object->providerViewLink) {
            $data['providerViewLink'] = $object->providerViewLink;
        }

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = SamsungFlatKeys::locations($locations);
        }

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->noNetworkSupport) {
            $data['noNetworkSupportYn'] = $object->noNetworkSupport ? 'Y' : 'N';
        }

        if (null !== $object->privacyMode) {
            $data['privacyModeYn'] = $object->privacyMode ? 'Y' : 'N';
        }

        if (null !== $object->extendedFields) {
            $data['extendedFields'] = $object->extendedFields;
        }

        if (null !== $object->text1) {
            $data['text1'] = $object->text1;
        }

        if (null !== $object->text2) {
            $data['text2'] = $object->text2;
        }

        if (null !== $object->text3) {
            $data['text3'] = $object->text3;
        }

        if (null !== $object->text4) {
            $data['text4'] = $object->text4;
        }

        if (null !== $object->text5) {
            $data['text5'] = $object->text5;
        }

        if (null !== $object->text6) {
            $data['text6'] = $object->text6;
        }

        if (null !== $object->text7) {
            $data['text7'] = $object->text7;
        }

        if (null !== $object->text8) {
            $data['text8'] = $object->text8;
        }

        if (null !== $object->text9) {
            $data['text9'] = $object->text9;
        }

        if (null !== $object->text10) {
            $data['text10'] = $object->text10;
        }

        if (null !== $object->text11) {
            $data['text11'] = $object->text11;
        }

        if (null !== $object->text12) {
            $data['text12'] = $object->text12;
        }

        if (\is_string($object->image1)) {
            $data['image1'] = $object->image1;
        } elseif (null !== $object->image1) {
            $data += SamsungFlatKeys::prefix('image1', $this->normalizer->normalize($object->image1, $format, $context));
        }

        if (null !== $object->image1Status) {
            $data['image1.status'] = $object->image1Status;
        }

        if (null !== $object->startDateDetails) {
            $data += SamsungFlatKeys::dateDetails('startDate', $this->normalizer->normalize($object->startDateDetails, $format, $context), SamsungFlatKeys::GENERIC_DATE_DETAILS);
        }

        if (null !== $object->endDateDetails) {
            $data += SamsungFlatKeys::dateDetails('endDate', $this->normalizer->normalize($object->endDateDetails, $format, $context), SamsungFlatKeys::GENERIC_DATE_DETAILS);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof GenericAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [GenericAttributes::class => true];
    }
}
