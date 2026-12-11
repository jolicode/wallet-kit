<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SamsungProvisionType from SamsungProvision
 */
class SamsungProvisionNormalizer implements NormalizerInterface
{
    /**
     * @param SamsungProvision     $object
     * @param array<string, mixed> $context
     *
     * @return SamsungProvisionType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = ['data' => $object->data];

        if (null !== $object->interval) {
            $data['interval'] = $object->interval;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SamsungProvision;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SamsungProvision::class => true];
    }
}
