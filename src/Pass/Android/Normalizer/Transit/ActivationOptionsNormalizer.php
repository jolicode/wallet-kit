<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Transit;

use Jolicode\WalletKit\Pass\Android\Model\Transit\ActivationOptions;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type ActivationOptionsType from ActivationOptions
 */
class ActivationOptionsNormalizer implements NormalizerInterface
{
    /**
     * @param ActivationOptions    $object
     * @param array<string, mixed> $context
     *
     * @return ActivationOptionsType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->activationUrl) {
            $data['activationUrl'] = $object->activationUrl;
        }

        if (null !== $object->allowReactivation) {
            $data['allowReactivation'] = $object->allowReactivation;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ActivationOptions;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [ActivationOptions::class => true];
    }
}
