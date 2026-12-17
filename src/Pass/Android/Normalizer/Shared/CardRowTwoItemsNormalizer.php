<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTwoItems;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type CardRowTwoItemsType from CardRowTwoItems
 */
class CardRowTwoItemsNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param CardRowTwoItems      $object
     * @param array<string, mixed> $context
     *
     * @return CardRowTwoItemsType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->startItem) {
            $data['startItem'] = $this->normalizer->normalize($object->startItem, $format, $context);
        }

        if (null !== $object->endItem) {
            $data['endItem'] = $this->normalizer->normalize($object->endItem, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CardRowTwoItems;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [CardRowTwoItems::class => true];
    }
}
