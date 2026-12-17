<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty;

use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgramMerchantSignupInfo;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\SharedDataTypeEnum;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleDenormalizerTrait;
use Jolicode\WalletKit\Pass\Android\Normalizer\GoogleEnumValue;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type DiscoverableProgramMerchantSignupInfoType from DiscoverableProgramMerchantSignupInfo
 */
class DiscoverableProgramMerchantSignupInfoNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use GoogleDenormalizerTrait;
    use NormalizerAwareTrait;

    /**
     * @param DiscoverableProgramMerchantSignupInfo $object
     * @param array<string, mixed>                  $context
     *
     * @return DiscoverableProgramMerchantSignupInfoType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->signupWebsite) {
            $data['signupWebsite'] = $this->normalizer->normalize($object->signupWebsite, $format, $context);
        }

        if (null !== $object->signupSharedDatas) {
            $data['signupSharedDatas'] = array_map(static fn ($item) => GoogleEnumValue::value($item), $object->signupSharedDatas);
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DiscoverableProgramMerchantSignupInfo;
    }

    /** @return array<string, class-string> */
    protected function denormalizationListTypes(): array
    {
        return [
            'signupSharedDatas' => SharedDataTypeEnum::class,
        ];
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [DiscoverableProgramMerchantSignupInfo::class => true];
    }
}
