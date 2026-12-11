<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\EventTicket;

use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\SamsungRelatedCoupon;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SamsungRelatedCouponType from SamsungRelatedCoupon
 */
class SamsungRelatedCouponNormalizer implements NormalizerInterface
{
    /**
     * @param SamsungRelatedCoupon $object
     * @param array<string, mixed> $context
     *
     * @return SamsungRelatedCouponType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = ['title' => $object->title];

        if (null !== $object->subtitle) {
            $data['subtitle'] = $object->subtitle;
        }

        if (null !== $object->providerName) {
            $data['providerName'] = $object->providerName;
        }

        if (null !== $object->imageFileSrc) {
            $data['imageFileSrc'] = $object->imageFileSrc;
        }

        if (null !== $object->noticeDescription) {
            $data['noticeDescription'] = $object->noticeDescription;
        }

        if (null !== $object->notificationTime) {
            $data['notificationTime'] = $object->notificationTime;
        }

        if (null !== $object->value) {
            $data['value'] = $object->value;
        }

        if (null !== $object->serialType) {
            $data['serialType'] = $object->serialType->value;
        }

        if (null !== $object->ptFormat) {
            $data['ptFormat'] = $object->ptFormat->value;
        }

        if (null !== $object->ptSubFormat) {
            $data['ptSubFormat'] = $object->ptSubFormat->value;
        }

        if (null !== $object->errorCorrectionLevel) {
            $data['errorCorrectionLevel'] = $object->errorCorrectionLevel;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SamsungRelatedCoupon;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SamsungRelatedCoupon::class => true];
    }
}
