<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type ImageUriType from ImageUri
 */
class ImageUriNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;

    /**
     * @param ImageUri             $object
     * @param array<string, mixed> $context
     *
     * @return ImageUriType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->uri) {
            $data['uri'] = $object->uri;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ImageUri;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [ImageUri::class => true];
    }
}
