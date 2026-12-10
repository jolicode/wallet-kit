<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Flight;

use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingPolicy;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type BoardingAndSeatingPolicyType from BoardingAndSeatingPolicy
 */
class BoardingAndSeatingPolicyNormalizer implements NormalizerInterface
{
    /**
     * @param BoardingAndSeatingPolicy $object
     * @param array<string, mixed>     $context
     *
     * @return BoardingAndSeatingPolicyType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->boardingPolicy) {
            $data['boardingPolicy'] = $object->boardingPolicy->value;
        }

        if (null !== $object->seatClassPolicy) {
            $data['seatClassPolicy'] = $object->seatClassPolicy->value;
        }

        return $data;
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
