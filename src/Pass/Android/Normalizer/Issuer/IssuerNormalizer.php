<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Issuer;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerContactInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTapMerchantData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type IssuerType from Issuer
 */
class IssuerNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;
    use NormalizerAwareTrait;

    /**
     * @param Issuer               $object
     * @param array<string, mixed> $context
     *
     * @return IssuerType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->issuerId) {
            $data['issuerId'] = $object->issuerId;
        }

        if (null !== $object->name) {
            $data['name'] = $object->name;
        }

        if (null !== $object->homepageUrl) {
            $data['homepageUrl'] = $object->homepageUrl;
        }

        if (null !== $object->contactInfo) {
            $data['contactInfo'] = $this->normalizer->normalize($object->contactInfo, $format, $context);
        }

        if (null !== $object->smartTapMerchantData) {
            $data['smartTapMerchantData'] = $this->normalizer->normalize($object->smartTapMerchantData, $format, $context);
        }

        if (null !== $object->callbackOptions) {
            $data['callbackOptions'] = $this->normalizer->normalize($object->callbackOptions, $format, $context);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Issuer;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): Issuer
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet issuer data must be an array.');
        }

        return new Issuer(
            issuerId: \array_key_exists('issuerId', $data) ? (string) $data['issuerId'] : null,
            name: \array_key_exists('name', $data) ? (string) $data['name'] : null,
            homepageUrl: \array_key_exists('homepageUrl', $data) ? (string) $data['homepageUrl'] : null,
            contactInfo: \array_key_exists('contactInfo', $data) ? $this->denormalizer->denormalize($data['contactInfo'], IssuerContactInfo::class, $format, $context) : null,
            smartTapMerchantData: \array_key_exists('smartTapMerchantData', $data) ? $this->denormalizer->denormalize($data['smartTapMerchantData'], SmartTapMerchantData::class, $format, $context) : null,
            callbackOptions: \array_key_exists('callbackOptions', $data) ? $this->denormalizer->denormalize($data['callbackOptions'], CallbackOptions::class, $format, $context) : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return Issuer::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Issuer::class => true];
    }
}
