<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerContactInfo;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type IssuerContactInfoType from IssuerContactInfo
 */
class IssuerContactInfoNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @param IssuerContactInfo    $object
     * @param array<string, mixed> $context
     *
     * @return IssuerContactInfoType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->name) {
            $data['name'] = $object->name;
        }

        if (null !== $object->phone) {
            $data['phone'] = $object->phone;
        }

        if (null !== $object->email) {
            $data['email'] = $object->email;
        }

        if (null !== $object->alertsEmails) {
            $data['alertsEmails'] = $object->alertsEmails;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof IssuerContactInfo;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): IssuerContactInfo
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet issuer contact info data must be an array.');
        }

        return new IssuerContactInfo(
            name: \array_key_exists('name', $data) ? (string) $data['name'] : null,
            phone: \array_key_exists('phone', $data) ? (string) $data['phone'] : null,
            email: \array_key_exists('email', $data) ? (string) $data['email'] : null,
            alertsEmails: \array_key_exists('alertsEmails', $data) && \is_array($data['alertsEmails']) ? array_values(array_map(strval(...), $data['alertsEmails'])) : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return IssuerContactInfo::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [IssuerContactInfo::class => true];
    }
}
