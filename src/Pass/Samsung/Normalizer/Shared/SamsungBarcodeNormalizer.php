<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SamsungBarcodeType from SamsungBarcode
 */
class SamsungBarcodeNormalizer implements NormalizerInterface
{
    /**
     * @param SamsungBarcode       $object
     * @param array<string, mixed> $context
     *
     * @return SamsungBarcodeType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'serialType' => $object->serialType->value,
        ];

        if (null !== $object->value) {
            $data['value'] = $object->value;
        }

        if (null !== $object->value2) {
            $data['value2'] = $object->value2;
        }

        if (null !== $object->ptFormat) {
            $data['ptFormat'] = $object->ptFormat->value;
        }

        if (null !== $object->ptSubFormat) {
            $data['ptSubFormat'] = $object->ptSubFormat->value;
        }

        if (null !== $object->pin) {
            $data['pin'] = $object->pin;
        }

        if (null !== $object->errorCorrectionLevel) {
            $data['errorCorrectionLevel'] = $object->errorCorrectionLevel;
        }

        if (null !== $object->generationType) {
            $data['generationType'] = $object->generationType;
        }

        if (null !== $object->interval) {
            $data['interval'] = $object->interval;
        }

        if (null !== $object->visibleFrom) {
            $data['visibleFrom'] = $object->visibleFrom;
        }

        if (null !== $object->antiFraudAnimation) {
            $data['antiFraudAnimationYn'] = $object->antiFraudAnimation ? 'Y' : 'N';
        }

        if (null !== $object->secretKeyEncoding) {
            $data['secretKeyEncoding'] = $object->secretKeyEncoding;
        }

        if (null !== $object->secretKey) {
            $data['secretKey'] = $object->secretKey;
        }

        if (null !== $object->totpAlgorithm) {
            $data['totpAlgorithm'] = $object->totpAlgorithm;
        }

        if (null !== $object->totpDigits) {
            $data['totpDigits'] = $object->totpDigits;
        }

        if (null !== $object->totpPeriodMillis) {
            $data['totpPeriodMillis'] = $object->totpPeriodMillis;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SamsungBarcode;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SamsungBarcode::class => true];
    }
}
