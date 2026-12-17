<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfoActionEnum;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SignUpInfo;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type IssuerToUserInfoType from IssuerToUserInfo
 */
class IssuerToUserInfoNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;
    use NormalizerAwareTrait;

    /**
     * @param IssuerToUserInfo     $object
     * @param array<string, mixed> $context
     *
     * @return IssuerToUserInfoType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->action) {
            $data['action'] = GoogleEnumValue::value($object->action);
        }

        if (null !== $object->value) {
            $data['value'] = $object->value;
        }

        if (null !== $object->signUpInfo) {
            $data['signUpInfo'] = $this->normalizer->normalize($object->signUpInfo, $format, $context);
        }

        if (null !== $object->url) {
            $data['url'] = $object->url;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof IssuerToUserInfo;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): IssuerToUserInfo
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet issuer-to-user info data must be an array.');
        }

        return new IssuerToUserInfo(
            action: \array_key_exists('action', $data) ? GoogleEnumValue::from(IssuerToUserInfoActionEnum::class, $data['action']) : null,
            value: \array_key_exists('value', $data) ? (string) $data['value'] : null,
            signUpInfo: \array_key_exists('signUpInfo', $data) ? $this->denormalizer->denormalize($data['signUpInfo'], SignUpInfo::class, $format, $context) : null,
            url: \array_key_exists('url', $data) ? (string) $data['url'] : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return IssuerToUserInfo::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [IssuerToUserInfo::class => true];
    }
}
