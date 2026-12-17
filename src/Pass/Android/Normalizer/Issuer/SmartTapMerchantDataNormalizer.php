<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\AuthenticationKey;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTapMerchantData;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SmartTapMerchantDataType from SmartTapMerchantData
 */
class SmartTapMerchantDataNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;
    use NormalizerAwareTrait;

    /**
     * @param SmartTapMerchantData $object
     * @param array<string, mixed> $context
     *
     * @return SmartTapMerchantDataType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->smartTapMerchantId) {
            $data['smartTapMerchantId'] = $object->smartTapMerchantId;
        }

        if (null !== $object->authenticationKeys) {
            $data['authenticationKeys'] = array_map(
                fn (AuthenticationKey $key) => $this->normalizer->normalize($key, $format, $context),
                $object->authenticationKeys,
            );
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SmartTapMerchantData;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): SmartTapMerchantData
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet Smart Tap merchant data must be an array.');
        }

        $keys = null;
        if (\array_key_exists('authenticationKeys', $data) && \is_array($data['authenticationKeys'])) {
            $keys = [];
            foreach ($data['authenticationKeys'] as $key) {
                $keys[] = $this->denormalizer->denormalize($key, AuthenticationKey::class, $format, $context);
            }
        }

        return new SmartTapMerchantData(
            smartTapMerchantId: \array_key_exists('smartTapMerchantId', $data) ? (string) $data['smartTapMerchantId'] : null,
            authenticationKeys: $keys,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return SmartTapMerchantData::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SmartTapMerchantData::class => true];
    }
}
