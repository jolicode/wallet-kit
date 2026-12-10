<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\DetailsTemplateOverride;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type DetailsTemplateOverrideType from DetailsTemplateOverride
 */
class DetailsTemplateOverrideNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param DetailsTemplateOverride $object
     * @param array<string, mixed>    $context
     *
     * @return DetailsTemplateOverrideType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->detailsItemInfos) {
            $items = [];
            foreach ($object->detailsItemInfos as $item) {
                $items[] = $this->normalizer->normalize($item, $format, $context);
            }
            $data['detailsItemInfos'] = $items;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DetailsTemplateOverride;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [DetailsTemplateOverride::class => true];
    }
}
