<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcodeTotpDetails;
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcodeTotpDetailsTotpParameters;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type RotatingBarcodeTotpDetailsType from RotatingBarcodeTotpDetails
 */
class RotatingBarcodeTotpDetailsNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param RotatingBarcodeTotpDetails $object
     * @param array<string, mixed>       $context
     *
     * @return RotatingBarcodeTotpDetailsType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->parameters) {
            $parameters = [];
            foreach ($object->parameters as $parameter) {
                $parameters[] = $this->normalizer->normalize($parameter, $format, $context);
            }
            $data['parameters'] = $parameters;
        }

        if (null !== $object->periodMillis) {
            $data['periodMillis'] = $object->periodMillis;
        }

        if (null !== $object->algorithm) {
            $data['algorithm'] = GoogleEnumValue::value($object->algorithm);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof RotatingBarcodeTotpDetails;
    }

    /** @return array<string, class-string> */
    protected function denormalizationListTypes(): array
    {
        return [
            'parameters' => RotatingBarcodeTotpDetailsTotpParameters::class,
        ];
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [RotatingBarcodeTotpDetails::class => true];
    }
}
