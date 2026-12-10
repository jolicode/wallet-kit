<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldReference;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type FieldReferenceType from FieldReference
 */
class FieldReferenceNormalizer implements NormalizerInterface
{
    /**
     * @param FieldReference       $object
     * @param array<string, mixed> $context
     *
     * @return FieldReferenceType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->fieldPath) {
            $data['fieldPath'] = $object->fieldPath;
        }

        if (null !== $object->dateFormat) {
            $data['dateFormat'] = $object->dateFormat->value;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof FieldReference;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [FieldReference::class => true];
    }
}
