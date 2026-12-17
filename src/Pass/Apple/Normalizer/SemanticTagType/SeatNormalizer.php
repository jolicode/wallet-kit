<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType;

use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\Seat;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SeatType from Seat
 */
class SeatNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;

    /**
     * @param Seat                 $object
     * @param array<string, mixed> $context
     *
     * @return SeatType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->seatDescription) {
            $data['seatDescription'] = $object->seatDescription;
        }

        if (null !== $object->seatIdentifier) {
            $data['seatIdentifier'] = $object->seatIdentifier;
        }

        if (null !== $object->seatNumber) {
            $data['seatNumber'] = $object->seatNumber;
        }

        if (null !== $object->seatRow) {
            $data['seatRow'] = $object->seatRow;
        }

        if (null !== $object->seatSection) {
            $data['seatSection'] = $object->seatSection;
        }

        if (null !== $object->seatType) {
            $data['seatType'] = $object->seatType;
        }

        if (null !== $object->seatAisle) {
            $data['seatAisle'] = $object->seatAisle;
        }

        if (null !== $object->seatLevel) {
            $data['seatLevel'] = $object->seatLevel;
        }

        if (null !== $object->seatSectionColor) {
            $data['seatSectionColor'] = $object->seatSectionColor->rgb();
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Seat;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Seat::class => true];
    }
}
