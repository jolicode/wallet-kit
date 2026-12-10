<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Transit;

use Jolicode\WalletKit\Pass\Android\Model\Transit\DeviceContext;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type DeviceContextType from DeviceContext
 */
class DeviceContextNormalizer implements NormalizerInterface
{
    /**
     * @param DeviceContext        $object
     * @param array<string, mixed> $context
     *
     * @return DeviceContextType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->deviceToken) {
            $data['deviceToken'] = $object->deviceToken;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DeviceContext;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [DeviceContext::class => true];
    }
}
