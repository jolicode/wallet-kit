<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty;

use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgram;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type DiscoverableProgramType from DiscoverableProgram
 */
class DiscoverableProgramNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param DiscoverableProgram  $object
     * @param array<string, mixed> $context
     *
     * @return DiscoverableProgramType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->merchantSignupInfo) {
            $data['merchantSignupInfo'] = $this->normalizer->normalize($object->merchantSignupInfo, $format, $context);
        }

        if (null !== $object->merchantSigninInfo) {
            $data['merchantSigninInfo'] = $this->normalizer->normalize($object->merchantSigninInfo, $format, $context);
        }

        if (null !== $object->state) {
            $data['state'] = $object->state->value;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DiscoverableProgram;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [DiscoverableProgram::class => true];
    }
}
