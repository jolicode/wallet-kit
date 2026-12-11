<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SamsungDateDetailsType from SamsungDateDetails
 */
class SamsungDateDetailsNormalizer implements NormalizerInterface
{
    /**
     * @param SamsungDateDetails   $object
     * @param array<string, mixed> $context
     *
     * @return SamsungDateDetailsType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->time) {
            $data['time'] = $object->time;
        }

        if (null !== $object->zoneId) {
            $data['zoneId'] = $object->zoneId;
        }

        if (null !== $object->literalValue) {
            $data['literalValue'] = $object->literalValue;
        }

        if (null !== $object->address) {
            $data['address'] = $object->address;
        }

        if (null !== $object->relativeNotiTime) {
            $data['relativeNotiTime'] = $object->relativeNotiTime;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SamsungDateDetails;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SamsungDateDetails::class => true];
    }
}
