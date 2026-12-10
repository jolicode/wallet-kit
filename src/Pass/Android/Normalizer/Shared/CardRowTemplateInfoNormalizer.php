<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTemplateInfo;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type CardRowTemplateInfoType from CardRowTemplateInfo
 */
class CardRowTemplateInfoNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param CardRowTemplateInfo  $object
     * @param array<string, mixed> $context
     *
     * @return CardRowTemplateInfoType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->oneItem) {
            $data['oneItem'] = $this->normalizer->normalize($object->oneItem, $format, $context);
        }

        if (null !== $object->twoItems) {
            $data['twoItems'] = $this->normalizer->normalize($object->twoItems, $format, $context);
        }

        if (null !== $object->threeItems) {
            $data['threeItems'] = $this->normalizer->normalize($object->threeItems, $format, $context);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CardRowTemplateInfo;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [CardRowTemplateInfo::class => true];
    }
}
