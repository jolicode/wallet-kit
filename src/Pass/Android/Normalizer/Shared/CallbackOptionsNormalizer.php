<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Shared;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type CallbackOptionsType from CallbackOptions
 */
class CallbackOptionsNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @param CallbackOptions      $object
     * @param array<string, mixed> $context
     *
     * @return CallbackOptionsType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->url) {
            $data['url'] = $object->url;
        }

        if (null !== $object->updateRequestUrl) {
            $data['updateRequestUrl'] = $object->updateRequestUrl;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CallbackOptions;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): CallbackOptions
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Google Wallet callback options data must be an array.');
        }

        return new CallbackOptions(
            url: \array_key_exists('url', $data) ? (string) $data['url'] : null,
            updateRequestUrl: \array_key_exists('updateRequestUrl', $data) ? (string) $data['updateRequestUrl'] : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return CallbackOptions::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [CallbackOptions::class => true];
    }
}
