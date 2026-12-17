<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Android\Model\Shared\AppLinkData;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type AppLinkDataType from AppLinkData
 */
class AppLinkDataNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param AppLinkData          $object
     * @param array<string, mixed> $context
     *
     * @return AppLinkDataType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->androidAppLinkInfo) {
            $data['androidAppLinkInfo'] = $this->normalizer->normalize($object->androidAppLinkInfo, $format, $context);
        }

        if (null !== $object->iosAppLinkInfo) {
            $data['iosAppLinkInfo'] = $this->normalizer->normalize($object->iosAppLinkInfo, $format, $context);
        }

        if (null !== $object->webAppLinkInfo) {
            $data['webAppLinkInfo'] = $this->normalizer->normalize($object->webAppLinkInfo, $format, $context);
        }

        if (null !== $object->displayText) {
            $data['displayText'] = $this->normalizer->normalize($object->displayText, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof AppLinkData;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [AppLinkData::class => true];
    }
}
