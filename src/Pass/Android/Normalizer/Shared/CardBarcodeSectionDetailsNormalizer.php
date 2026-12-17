<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\CardBarcodeSectionDetails;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type CardBarcodeSectionDetailsType from CardBarcodeSectionDetails
 */
class CardBarcodeSectionDetailsNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param CardBarcodeSectionDetails $object
     * @param array<string, mixed>      $context
     *
     * @return CardBarcodeSectionDetailsType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->firstTopDetail) {
            $data['firstTopDetail'] = $this->normalizer->normalize($object->firstTopDetail, $format, $context);
        }

        if (null !== $object->firstBottomDetail) {
            $data['firstBottomDetail'] = $this->normalizer->normalize($object->firstBottomDetail, $format, $context);
        }

        if (null !== $object->secondTopDetail) {
            $data['secondTopDetail'] = $this->normalizer->normalize($object->secondTopDetail, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CardBarcodeSectionDetails;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [CardBarcodeSectionDetails::class => true];
    }
}
