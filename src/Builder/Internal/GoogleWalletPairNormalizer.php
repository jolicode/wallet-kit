<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Internal;

use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\NormalizedGoogleWalletPair;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Normalizes a GoogleWalletPair (or a NormalizedGoogleWalletPair) to
 * {"vertical": "…", "issuerClass": {…}, "passObject": {…}}, the class and object
 * being normalized by the wallet-kit Google normalizers.
 *
 * Denormalization only targets NormalizedGoogleWalletPair: the payloads are kept
 * as arrays, the Google models are not rebuilt.
 */
final class GoogleWalletPairNormalizer implements NormalizerInterface, DenormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param GoogleWalletPair|NormalizedGoogleWalletPair $object
     * @param array<string, mixed>                        $context
     *
     * @return array{vertical: string, issuerClass: mixed, passObject: mixed}
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array
    {
        if ($object instanceof NormalizedGoogleWalletPair) {
            return [
                'vertical' => $object->vertical->value,
                'issuerClass' => $object->issuerClass,
                'passObject' => $object->passObject,
            ];
        }

        return [
            'vertical' => $object->vertical->value,
            'issuerClass' => $this->normalizer->normalize($object->issuerClass, $format, $context),
            'passObject' => $this->normalizer->normalize($object->passObject, $format, $context),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof GoogleWalletPair || $data instanceof NormalizedGoogleWalletPair;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): NormalizedGoogleWalletPair
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException('Normalized Google Wallet pair data must be an array.');
        }

        foreach (['vertical', 'issuerClass', 'passObject'] as $key) {
            if (!\array_key_exists($key, $data)) {
                throw new InvalidPayloadException(\sprintf('Normalized Google Wallet pair data requires "%s".', $key));
            }
        }

        $vertical = GoogleVerticalEnum::tryFrom((string) $data['vertical']);

        if (null === $vertical) {
            throw new InvalidPayloadException(\sprintf('Unknown Google Wallet vertical "%s".', (string) $data['vertical']));
        }
        if (!\is_array($data['issuerClass']) || !\is_array($data['passObject'])) {
            throw new InvalidPayloadException('Normalized Google Wallet pair "issuerClass" and "passObject" must be arrays.');
        }

        /** @var array<string, mixed> $issuerClass */
        $issuerClass = $data['issuerClass'];
        /** @var array<string, mixed> $passObject */
        $passObject = $data['passObject'];

        return new NormalizedGoogleWalletPair($vertical, $issuerClass, $passObject);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return NormalizedGoogleWalletPair::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [
            GoogleWalletPair::class => true,
            NormalizedGoogleWalletPair::class => true,
        ];
    }
}
