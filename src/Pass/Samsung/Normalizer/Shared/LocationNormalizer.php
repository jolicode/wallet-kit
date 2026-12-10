<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SamsungLocationType from Location
 */
class LocationNormalizer implements NormalizerInterface
{
    /**
     * @param Location             $object
     * @param array<string, mixed> $context
     *
     * @return SamsungLocationType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'address' => $object->address,
            'name' => $object->name,
        ];

        if (null !== $object->lat) {
            $data['lat'] = $object->lat;
        }

        if (null !== $object->lng) {
            $data['lng'] = $object->lng;
        }

        if (null !== $object->geofenceType) {
            $data['geofenceType'] = $object->geofenceType;
        }

        if (null !== $object->message) {
            $data['message'] = $object->message;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Location;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Location::class => true];
    }
}
