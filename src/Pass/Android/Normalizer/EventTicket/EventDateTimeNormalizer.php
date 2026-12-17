<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket;

use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventDateTime;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type EventDateTimeType from EventDateTime
 */
class EventDateTimeNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param EventDateTime        $object
     * @param array<string, mixed> $context
     *
     * @return EventDateTimeType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->start) {
            $data['start'] = $object->start;
        }

        if (null !== $object->end) {
            $data['end'] = $object->end;
        }

        if (null !== $object->doorsOpen) {
            $data['doorsOpen'] = $object->doorsOpen;
        }

        if (null !== $object->doorsOpenLabel) {
            $data['doorsOpenLabel'] = GoogleEnumValue::value($object->doorsOpenLabel);
        }

        if (null !== $object->customDoorsOpenLabel) {
            $data['customDoorsOpenLabel'] = $this->normalizer->normalize($object->customDoorsOpenLabel, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof EventDateTime;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [EventDateTime::class => true];
    }
}
