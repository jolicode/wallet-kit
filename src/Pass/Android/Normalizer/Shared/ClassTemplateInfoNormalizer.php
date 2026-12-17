<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type ClassTemplateInfoType from ClassTemplateInfo
 */
class ClassTemplateInfoNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param ClassTemplateInfo    $object
     * @param array<string, mixed> $context
     *
     * @return ClassTemplateInfoType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->cardBarcodeSectionDetails) {
            $data['cardBarcodeSectionDetails'] = $this->normalizer->normalize($object->cardBarcodeSectionDetails, $format, $context);
        }

        if (null !== $object->cardTemplateOverride) {
            $data['cardTemplateOverride'] = $this->normalizer->normalize($object->cardTemplateOverride, $format, $context);
        }

        if (null !== $object->detailsTemplateOverride) {
            $data['detailsTemplateOverride'] = $this->normalizer->normalize($object->detailsTemplateOverride, $format, $context);
        }

        if (null !== $object->listTemplateOverride) {
            $data['listTemplateOverride'] = $this->normalizer->normalize($object->listTemplateOverride, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ClassTemplateInfo;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [ClassTemplateInfo::class => true];
    }
}
