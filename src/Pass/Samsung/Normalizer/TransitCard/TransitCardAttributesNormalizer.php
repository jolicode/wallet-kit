<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\TransitCard;

use Jolicode\WalletKit\Pass\Samsung\Model\TransitCard\TransitCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type TransitCardAttributesType from TransitCardAttributes
 */
class TransitCardAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param TransitCardAttributes $object
     * @param array<string, mixed>  $context
     *
     * @return TransitCardAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'providerName' => $object->providerName,
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
        ];

        if (null !== $object->groupingId) {
            $data['groupingId'] = $object->groupingId;
        }

        if (null !== $object->orderId) {
            $data['orderId'] = $object->orderId;
        }

        if (null !== $object->subtitle1) {
            $data['subtitle1'] = $object->subtitle1;
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
        }

        if (null !== $object->startDate) {
            $data['startDate'] = $object->startDate;
        }

        if (null !== $object->endDate) {
            $data['endDate'] = $object->endDate;
        }

        if (null !== $object->user) {
            $data['user'] = $object->user;
        }

        if (null !== $object->userType) {
            $data['userType'] = $object->userType;
        }

        if (null !== $object->issueDate) {
            $data['issueDate'] = $object->issueDate;
        }

        if (null !== $object->transitFare) {
            $data['transitFare'] = $object->transitFare;
        }

        if (null !== $object->departureName) {
            $data['departureName'] = $object->departureName;
        }

        if (null !== $object->arrivalName) {
            $data['arrivalName'] = $object->arrivalName;
        }

        if (null !== $object->seatNumber) {
            $data['seatNumber'] = $object->seatNumber;
        }

        if (null !== $object->passengerCount) {
            $data['passengerCount'] = $object->passengerCount;
        }

        if (null !== $object->totalTrips) {
            $data['totalTrips'] = $object->totalTrips;
        }

        if (null !== $object->remainingTrips) {
            $data['remainingTrips'] = $object->remainingTrips;
        }

        if (null !== $object->transitClass) {
            $data['transitClass'] = $object->transitClass;
        }

        if (null !== $object->transactions) {
            $data['transactions'] = $object->transactions;
        }

        if (null !== $object->identifier) {
            $data['identifier'] = $object->identifier;
        }

        if (null !== $object->routeInformation) {
            $data['routeInformation'] = $object->routeInformation;
        }

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = SamsungFlatKeys::locations($locations);
        }

        if (null !== $object->noticeDesc) {
            $data['noticeDesc'] = $object->noticeDesc;
        }

        if (null !== $object->csInfo) {
            $data['csInfo'] = $object->csInfo;
        }

        if (null !== $object->bgImage) {
            $data['bgImage'] = $object->bgImage;
        }

        if (null !== $object->bgColor) {
            $data['bgColor'] = $object->bgColor->hex();
        }

        if (null !== $object->fontColor) {
            $data['fontColor'] = $object->fontColor->value;
        }

        if (null !== $object->blinkColor) {
            $data['blinkColor'] = $object->blinkColor->hex();
        }

        if (null !== $object->barcode) {
            $data += SamsungFlatKeys::prefix('barcode', $this->normalizer->normalize($object->barcode, $format, $context));
        }

        if (null !== $object->merchantId) {
            $data['merchantId'] = $object->merchantId;
        }

        if (null !== $object->merchantName) {
            $data['merchantName'] = $object->merchantName;
        }

        if (null !== $object->balance) {
            $data['balance'] = $object->balance;
        }

        if (null !== $object->summaryUrl) {
            $data['summaryUrl'] = $object->summaryUrl;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof TransitCardAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [TransitCardAttributes::class => true];
    }
}
