<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Flight;

use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingPolicy;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type BoardingAndSeatingPolicyType from BoardingAndSeatingPolicy
 */
class BoardingAndSeatingPolicyNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;

    /**
     * @param BoardingAndSeatingPolicy $object
     * @param array<string, mixed>     $context
     *
     * @return BoardingAndSeatingPolicyType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->boardingPolicy) {
            $data['boardingPolicy'] = GoogleEnumValue::value($object->boardingPolicy);
        }

        if (null !== $object->seatClassPolicy) {
            $data['seatClassPolicy'] = GoogleEnumValue::value($object->seatClassPolicy);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof BoardingAndSeatingPolicy;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [BoardingAndSeatingPolicy::class => true];
    }
}
