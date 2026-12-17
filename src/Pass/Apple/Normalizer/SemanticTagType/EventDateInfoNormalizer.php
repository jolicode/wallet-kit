<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType;

use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\EventDateInfo;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type EventDateInfoType from EventDateInfo
 */
class EventDateInfoNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;

    /**
     * @param EventDateInfo        $object
     * @param array<string, mixed> $context
     *
     * @return EventDateInfoType|\ArrayObject<string, never>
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

        if (null !== $object->timeZone) {
            $data['timeZone'] = $object->timeZone;
        }

        if (null !== $object->unannounced) {
            $data['unannounced'] = $object->unannounced;
        }

        if (null !== $object->undetermined) {
            $data['undetermined'] = $object->undetermined;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof EventDateInfo;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [EventDateInfo::class => true];
    }
}
