<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassDateInformation;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassDateInformationType from UpcomingPassDateInformation
 */
class UpcomingPassDateInformationNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;

    /**
     * @param UpcomingPassDateInformation $object
     * @param array<string, mixed>        $context
     *
     * @return UpcomingPassDateInformationType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->date) {
            $data['date'] = $object->date;
        }

        if (null !== $object->ignoreTimeComponents) {
            $data['ignoreTimeComponents'] = $object->ignoreTimeComponents;
        }

        if (null !== $object->isAllDay) {
            $data['isAllDay'] = $object->isAllDay;
        }

        if (null !== $object->isUnannounced) {
            $data['isUnannounced'] = $object->isUnannounced;
        }

        if (null !== $object->isUndetermined) {
            $data['isUndetermined'] = $object->isUndetermined;
        }

        if (null !== $object->timeZone) {
            $data['timeZone'] = $object->timeZone;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof UpcomingPassDateInformation;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [UpcomingPassDateInformation::class => true];
    }
}
