<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SignUpInfo;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SignUpInfoType from SignUpInfo
 */
class SignUpInfoNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @param SignUpInfo           $object
     * @param array<string, mixed> $context
     *
     * @return SignUpInfoType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->classId) {
            $data['classId'] = $object->classId;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SignUpInfo;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): SignUpInfo
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet sign-up info data must be an array.');
        }

        return new SignUpInfo(
            classId: \array_key_exists('classId', $data) ? (string) $data['classId'] : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return SignUpInfo::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SignUpInfo::class => true];
    }
}
