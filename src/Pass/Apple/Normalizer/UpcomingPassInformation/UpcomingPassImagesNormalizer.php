<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImages;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassImagesType from UpcomingPassImages
 */
class UpcomingPassImagesNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param UpcomingPassImages   $object
     * @param array<string, mixed> $context
     *
     * @return UpcomingPassImagesType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->headerImage) {
            $data['headerImage'] = $this->normalizer->normalize($object->headerImage, $format, $context);
        }

        if (null !== $object->venueMap) {
            $data['venueMap'] = $this->normalizer->normalize($object->venueMap, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof UpcomingPassImages;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [UpcomingPassImages::class => true];
    }
}
