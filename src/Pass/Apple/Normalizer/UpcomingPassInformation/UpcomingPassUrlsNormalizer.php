<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassUrls;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type UpcomingPassUrlsType from UpcomingPassUrls
 */
class UpcomingPassUrlsNormalizer implements NormalizerInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;

    /**
     * @param UpcomingPassUrls     $object
     * @param array<string, mixed> $context
     *
     * @return UpcomingPassUrlsType|\ArrayObject<string, never>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (null !== $object->accessibilityURL) {
            $data['accessibilityURL'] = $object->accessibilityURL;
        }

        if (null !== $object->addOnURL) {
            $data['addOnURL'] = $object->addOnURL;
        }

        if (null !== $object->bagPolicyURL) {
            $data['bagPolicyURL'] = $object->bagPolicyURL;
        }

        if (null !== $object->contactVenueEmail) {
            $data['contactVenueEmail'] = $object->contactVenueEmail;
        }

        if (null !== $object->contactVenuePhoneNumber) {
            $data['contactVenuePhoneNumber'] = $object->contactVenuePhoneNumber;
        }

        if (null !== $object->contactVenueWebsite) {
            $data['contactVenueWebsite'] = $object->contactVenueWebsite;
        }

        if (null !== $object->directionsInformationURL) {
            $data['directionsInformationURL'] = $object->directionsInformationURL;
        }

        if (null !== $object->merchandiseURL) {
            $data['merchandiseURL'] = $object->merchandiseURL;
        }

        if (null !== $object->orderFoodURL) {
            $data['orderFoodURL'] = $object->orderFoodURL;
        }

        if (null !== $object->parkingInformationURL) {
            $data['parkingInformationURL'] = $object->parkingInformationURL;
        }

        if (null !== $object->purchaseParkingURL) {
            $data['purchaseParkingURL'] = $object->purchaseParkingURL;
        }

        if (null !== $object->sellURL) {
            $data['sellURL'] = $object->sellURL;
        }

        if (null !== $object->transferURL) {
            $data['transferURL'] = $object->transferURL;
        }

        if (null !== $object->transitInformationURL) {
            $data['transitInformationURL'] = $object->transitInformationURL;
        }

        return [] === $data ? new \ArrayObject() : $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof UpcomingPassUrls;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [UpcomingPassUrls::class => true];
    }
}
