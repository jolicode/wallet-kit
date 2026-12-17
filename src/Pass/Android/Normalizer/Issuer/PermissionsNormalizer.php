<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permissions;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type PermissionsType from Permissions
 */
class PermissionsNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;
    use NormalizerAwareTrait;

    /**
     * @param Permissions          $object
     * @param array<string, mixed> $context
     *
     * @return PermissionsType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->issuerId) {
            $data['issuerId'] = $object->issuerId;
        }

        if (null !== $object->permissions) {
            $data['permissions'] = array_map(
                fn (Permission $permission) => $this->normalizer->normalize($permission, $format, $context),
                $object->permissions,
            );
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Permissions;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): Permissions
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet permissions data must be an array.');
        }

        $permissions = null;
        if (\array_key_exists('permissions', $data) && \is_array($data['permissions'])) {
            $permissions = [];
            foreach ($data['permissions'] as $permission) {
                $permissions[] = $this->denormalizer->denormalize($permission, Permission::class, $format, $context);
            }
        }

        return new Permissions(
            issuerId: \array_key_exists('issuerId', $data) ? (string) $data['issuerId'] : null,
            permissions: $permissions,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return Permissions::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Permissions::class => true];
    }
}
