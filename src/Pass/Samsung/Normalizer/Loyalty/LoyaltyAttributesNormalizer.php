<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Loyalty;

use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type LoyaltyAttributesType from LoyaltyAttributes
 */
class LoyaltyAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param LoyaltyAttributes    $object
     * @param array<string, mixed> $context
     *
     * @return LoyaltyAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'providerName' => $object->providerName,
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
        ];

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
        }

        if (null !== $object->startDate) {
            $data['startDate'] = $object->startDate;
        }

        if (null !== $object->endDate) {
            $data['endDate'] = $object->endDate;
        }

        if (null !== $object->barcode) {
            $data += SamsungFlatKeys::prefix('barcode', $this->normalizer->normalize($object->barcode, $format, $context));
        }

        if (null !== $object->bgColor) {
            $data['bgColor'] = $object->bgColor->hex();
        }

        if (null !== $object->fontColor) {
            $data['fontColor'] = $object->fontColor->value;
        }

        if (null !== $object->bgImage) {
            $data['bgImage'] = $object->bgImage;
        }

        if (null !== $object->blinkColor) {
            $data['blinkColor'] = $object->blinkColor->hex();
        }

        if (null !== $object->noticeDesc) {
            $data['noticeDesc'] = $object->noticeDesc;
        }

        if (null !== $object->csInfo) {
            $data['csInfo'] = $object->csInfo;
        }

        if (null !== $object->merchantId) {
            $data['merchantId'] = $object->merchantId;
        }

        if (null !== $object->merchantName) {
            $data['merchantName'] = $object->merchantName;
        }

        if (null !== $object->amount) {
            $data['amount'] = $object->amount;
        }

        if (null !== $object->balance) {
            $data['balance'] = $object->balance;
        }

        if (null !== $object->summaryUrl) {
            $data['summaryUrl'] = $object->summaryUrl;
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

        if (null !== $object->user) {
            $data['user'] = $object->user;
        }

        if (null !== $object->eventId) {
            $data['eventId'] = $object->eventId;
        }

        if (null !== $object->groupingId) {
            $data['groupingId'] = $object->groupingId;
        }

        if (null !== $object->orderId) {
            $data['orderId'] = $object->orderId;
        }

        if (null !== $object->subtitle1) {
            $data['subtitle1'] = $object->subtitle1;
        }

        if (null !== $object->extendedFields) {
            $data['extendedFields'] = $object->extendedFields;
        }

        if (null !== $object->level) {
            $data['level'] = $object->level;
        }

        if (\is_string($object->idPhoto)) {
            $data['idPhoto'] = $object->idPhoto;
        } elseif (null !== $object->idPhoto) {
            $data += SamsungFlatKeys::prefix('idPhoto', $this->normalizer->normalize($object->idPhoto, $format, $context), 'data');
        }

        if (null !== $object->selectorId) {
            $data['selectorId'] = $object->selectorId;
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
        return $data instanceof LoyaltyAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [LoyaltyAttributes::class => true];
    }
}
