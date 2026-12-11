<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Pass\Apple\Model\FeaturedAction;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type FeaturedActionType from FeaturedAction
 */
class FeaturedActionNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;

    /**
     * @param FeaturedAction       $object
     * @param array<string, mixed> $context
     *
     * @return FeaturedActionType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'identifier' => $object->identifier,
            'type' => $object->type,
        ];

        if (null !== $object->url) {
            $data['url'] = $object->url;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof FeaturedAction;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [FeaturedAction::class => true];
    }
}
