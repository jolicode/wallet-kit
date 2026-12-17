<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTap;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SmartTapType from SmartTap
 */
class SmartTapNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;
    use NormalizerAwareTrait;

    /**
     * @param SmartTap             $object
     * @param array<string, mixed> $context
     *
     * @return SmartTapType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->id) {
            $data['id'] = $object->id;
        }

        if (null !== $object->merchantId) {
            $data['merchantId'] = $object->merchantId;
        }

        if (null !== $object->infos) {
            $data['infos'] = array_map(
                fn (IssuerToUserInfo $info) => $this->normalizer->normalize($info, $format, $context),
                $object->infos,
            );
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SmartTap;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): SmartTap
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet Smart Tap data must be an array.');
        }

        $infos = null;
        if (\array_key_exists('infos', $data) && \is_array($data['infos'])) {
            $infos = [];
            foreach ($data['infos'] as $info) {
                $infos[] = $this->denormalizer->denormalize($info, IssuerToUserInfo::class, $format, $context);
            }
        }

        return new SmartTap(
            id: \array_key_exists('id', $data) ? (string) $data['id'] : null,
            merchantId: \array_key_exists('merchantId', $data) ? (string) $data['merchantId'] : null,
            infos: $infos,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return SmartTap::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SmartTap::class => true];
    }
}
