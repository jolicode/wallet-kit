<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SecurityAnimationType from SecurityAnimation
 */
class SecurityAnimationNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;

    /**
     * @param SecurityAnimation    $object
     * @param array<string, mixed> $context
     *
     * @return SecurityAnimationType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->animationType) {
            $data['animationType'] = GoogleEnumValue::value($object->animationType);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SecurityAnimation;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SecurityAnimation::class => true];
    }
}
