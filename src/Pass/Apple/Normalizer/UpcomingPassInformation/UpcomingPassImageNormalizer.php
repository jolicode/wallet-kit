<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImage;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassImageType from UpcomingPassImage
 */
class UpcomingPassImageNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param UpcomingPassImage    $object
     * @param array<string, mixed> $context
     *
     * @return UpcomingPassImageType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if ([] !== $object->urls) {
            $urls = [];
            foreach ($object->urls as $url) {
                $urls[] = $this->normalizer->normalize($url, $format, $context);
            }
            $data['URLs'] = $urls;
        }

        if (null !== $object->reuseExisting) {
            $data['reuseExisting'] = $object->reuseExisting;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof UpcomingPassImage;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [UpcomingPassImage::class => true];
    }
}
