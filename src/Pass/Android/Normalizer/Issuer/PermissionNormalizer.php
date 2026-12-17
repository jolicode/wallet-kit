<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\PermissionRoleEnum;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type PermissionType from Permission
 */
class PermissionNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @param Permission           $object
     * @param array<string, mixed> $context
     *
     * @return PermissionType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->emailAddress) {
            $data['emailAddress'] = $object->emailAddress;
        }

        if (null !== $object->role) {
            $data['role'] = GoogleEnumValue::value($object->role);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Permission;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): Permission
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet permission data must be an array.');
        }

        return new Permission(
            emailAddress: \array_key_exists('emailAddress', $data) ? (string) $data['emailAddress'] : null,
            role: \array_key_exists('role', $data) ? GoogleEnumValue::from(PermissionRoleEnum::class, $data['role']) : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return Permission::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Permission::class => true];
    }
}
