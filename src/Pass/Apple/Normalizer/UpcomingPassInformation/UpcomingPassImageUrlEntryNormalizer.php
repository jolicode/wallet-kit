<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImageUrlEntry;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassImageUrlEntryType from UpcomingPassImageUrlEntry
 */
class UpcomingPassImageUrlEntryNormalizer implements NormalizerInterface
{
    /**
     * @param UpcomingPassImageUrlEntry $object
     * @param array<string, mixed>      $context
     *
     * @return UpcomingPassImageUrlEntryType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'URL' => $object->url,
            'SHA256' => $object->sha256,
        ];

        if (null !== $object->scale) {
            $data['scale'] = $object->scale;
        }

        if (null !== $object->size) {
            $data['size'] = $object->size;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof UpcomingPassImageUrlEntry;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [UpcomingPassImageUrlEntry::class => true];
    }
}
