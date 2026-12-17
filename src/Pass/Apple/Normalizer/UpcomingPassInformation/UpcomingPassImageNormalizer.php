<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImage;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImageUrlEntry;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassImageType from UpcomingPassImage
 */
class UpcomingPassImageNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param UpcomingPassImage    $object
     * @param array<string, mixed> $context
     *
     * @return UpcomingPassImageType|\ArrayObject<string, never>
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

        return [] === $data ? new \ArrayObject() : $data;
    }

    protected function denormalizationListTypes(): array
    {
        return ['urls' => UpcomingPassImageUrlEntry::class];
    }

    protected function denormalizationKeys(): array
    {
        return ['urls' => 'URLs'];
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
