<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\AuthenticationKey;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type AuthenticationKeyType from AuthenticationKey
 */
class AuthenticationKeyNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @param AuthenticationKey    $object
     * @param array<string, mixed> $context
     *
     * @return AuthenticationKeyType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->id) {
            $data['id'] = $object->id;
        }

        if (null !== $object->publicKeyPem) {
            $data['publicKeyPem'] = $object->publicKeyPem;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof AuthenticationKey;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): AuthenticationKey
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet authentication key data must be an array.');
        }

        return new AuthenticationKey(
            id: \array_key_exists('id', $data) ? (int) $data['id'] : null,
            publicKeyPem: \array_key_exists('publicKeyPem', $data) ? (string) $data['publicKeyPem'] : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return AuthenticationKey::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [AuthenticationKey::class => true];
    }
}
