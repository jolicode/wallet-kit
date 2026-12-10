<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Jolicode\WalletKit\Pass\Apple\Model\PersonalizationFieldEnum;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type PersonalizationType from Personalization
 */
class PersonalizationNormalizer implements NormalizerInterface
{
    /**
     * @param Personalization      $object
     * @param array<string, mixed> $context
     *
     * @return PersonalizationType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'requiredPersonalizationFields' => array_map(static fn (PersonalizationFieldEnum $field): string => $field->value, $object->requiredPersonalizationFields),
            'description' => $object->description,
        ];

        if (null !== $object->termsAndConditions) {
            $data['termsAndConditions'] = $object->termsAndConditions;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Personalization;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Personalization::class => true];
    }
}
