<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\TemplateItem;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type TemplateItemType from TemplateItem
 */
class TemplateItemNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param TemplateItem         $object
     * @param array<string, mixed> $context
     *
     * @return TemplateItemType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->firstValue) {
            $data['firstValue'] = $this->normalizer->normalize($object->firstValue, $format, $context);
        }

        if (null !== $object->secondValue) {
            $data['secondValue'] = $this->normalizer->normalize($object->secondValue, $format, $context);
        }

        if (null !== $object->predefinedItem) {
            $data['predefinedItem'] = $object->predefinedItem->value;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof TemplateItem;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [TemplateItem::class => true];
    }
}
