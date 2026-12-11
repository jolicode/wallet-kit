<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type SamsungFileType from SamsungFile
 */
class SamsungFileNormalizer implements NormalizerInterface
{
    /**
     * @param SamsungFile          $object
     * @param array<string, mixed> $context
     *
     * @return SamsungFileType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = ['data' => $object->data];

        if (null !== $object->format) {
            $data['format'] = $object->format;
        }

        if (null !== $object->status) {
            $data['status'] = $object->status;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SamsungFile;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [SamsungFile::class => true];
    }
}
