<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\ValueAddedModuleData;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type ValueAddedModuleDataType from ValueAddedModuleData
 */
class ValueAddedModuleDataNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param ValueAddedModuleData $object
     * @param array<string, mixed> $context
     *
     * @return ValueAddedModuleDataType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->header) {
            $data['header'] = $this->normalizer->normalize($object->header, $format, $context);
        }

        if (null !== $object->body) {
            $data['body'] = $this->normalizer->normalize($object->body, $format, $context);
        }

        if (null !== $object->image) {
            $data['image'] = $this->normalizer->normalize($object->image, $format, $context);
        }

        if (null !== $object->uri) {
            $data['uri'] = $object->uri;
        }

        if (null !== $object->sortIndex) {
            $data['sortIndex'] = $object->sortIndex;
        }

        if (null !== $object->viewConstraints) {
            $data['viewConstraints'] = $this->normalizer->normalize($object->viewConstraints, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ValueAddedModuleData;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [ValueAddedModuleData::class => true];
    }
}
