<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformationEntry;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassInformationEntryType from UpcomingPassInformationEntry
 */
class UpcomingPassInformationEntryNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param UpcomingPassInformationEntry $object
     * @param array<string, mixed>         $context
     *
     * @return UpcomingPassInformationEntryType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'identifier' => $object->identifier,
            'name' => $object->name,
            'type' => $object->type->value,
        ];

        if (null !== $object->isActive) {
            $data['isActive'] = $object->isActive;
        }

        if (null !== $object->dateInformation) {
            $data['dateInformation'] = $this->normalizer->normalize($object->dateInformation, $format, $context);
        }

        if (null !== $object->semantics) {
            $data['semantics'] = $this->normalizer->normalize($object->semantics, $format, $context);
        }

        if (null !== $object->urls) {
            $data['URLs'] = $this->normalizer->normalize($object->urls, $format, $context);
        }

        if (null !== $object->images) {
            $data['images'] = $this->normalizer->normalize($object->images, $format, $context);
        }

        if ([] !== $object->backFields) {
            $fields = [];
            foreach ($object->backFields as $field) {
                $fields[] = $this->normalizer->normalize($field, $format, $context);
            }
            $data['backFields'] = $fields;
        }

        if ([] !== $object->additionalInfoFields) {
            $fields = [];
            foreach ($object->additionalInfoFields as $field) {
                $fields[] = $this->normalizer->normalize($field, $format, $context);
            }
            $data['additionalInfoFields'] = $fields;
        }

        if (null !== $object->auxiliaryStoreIdentifiers) {
            $data['auxiliaryStoreIdentifiers'] = $object->auxiliaryStoreIdentifiers;
        }

        return $data;
    }

    protected function denormalizationListTypes(): array
    {
        return ['backFields' => Field::class, 'additionalInfoFields' => Field::class];
    }

    protected function denormalizationKeys(): array
    {
        return ['urls' => 'URLs'];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof UpcomingPassInformationEntry;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [UpcomingPassInformationEntry::class => true];
    }
}
