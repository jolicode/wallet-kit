<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty;

use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgramMerchantSignupInfo;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\SharedDataTypeEnum;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type DiscoverableProgramMerchantSignupInfoType from DiscoverableProgramMerchantSignupInfo
 */
class DiscoverableProgramMerchantSignupInfoNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param DiscoverableProgramMerchantSignupInfo $object
     * @param array<string, mixed>                  $context
     *
     * @return DiscoverableProgramMerchantSignupInfoType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->signupWebsite) {
            $data['signupWebsite'] = $this->normalizer->normalize($object->signupWebsite, $format, $context);
        }

        if (null !== $object->signupSharedDatas) {
            $data['signupSharedDatas'] = array_map(static fn (SharedDataTypeEnum $value): string => $value->value, $object->signupSharedDatas);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DiscoverableProgramMerchantSignupInfo;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [DiscoverableProgramMerchantSignupInfo::class => true];
    }
}
