<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Reservation;

use Jolicode\WalletKit\Pass\Samsung\Model\Reservation\ReservationAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type ReservationAttributesType from ReservationAttributes
 */
class ReservationAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param ReservationAttributes $object
     * @param array<string, mixed>  $context
     *
     * @return ReservationAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
            'mainImg' => $object->mainImg,
            'reservationNumber' => $object->reservationNumber,
            'fullName' => $object->fullName,
            'firstName' => $object->firstName,
            'lastName' => $object->lastName,
            'phoneNumber' => $object->phoneNumber,
        ];

        if (null !== $object->subtitle) {
            $data['subtitle'] = $object->subtitle;
        }

        if (null !== $object->groupingId) {
            $data['groupingId'] = $object->groupingId;
        }

        if (null !== $object->linkingId) {
            $data['linkingId'] = $object->linkingId;
        }

        if (null !== $object->linkingOrder) {
            $data['linkingOrder'] = $object->linkingOrder;
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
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

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->noNetworkSupport) {
            $data['noNetworkSupportYn'] = $object->noNetworkSupport ? 'Y' : 'N';
        }

        if (null !== $object->providerName) {
            $data['providerName'] = $object->providerName;
        }

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = SamsungFlatKeys::locations($locations);
        }

        if (null !== $object->csInfo) {
            $data['csInfo'] = $object->csInfo;
        }

        if (null !== $object->summaryUrl) {
            $data['summaryUrl'] = $object->summaryUrl;
        }

        if (null !== $object->parentRefId) {
            $data['parentRefId'] = $object->parentRefId;
        }

        if (null !== $object->startDate) {
            $data['startDate'] = $object->startDate;
        }

        if (null !== $object->endDate) {
            $data['endDate'] = $object->endDate;
        }

        if (null !== $object->noticeDesc) {
            $data['noticeDesc'] = $object->noticeDesc;
        }

        if (null !== $object->agentName) {
            $data['agentName'] = $object->agentName;
        }

        if (null !== $object->agentContactNumber) {
            $data['agentContactNumber'] = $object->agentContactNumber;
        }

        if (null !== $object->reservationAmount) {
            $data['reservationAmount'] = $object->reservationAmount;
        }

        if (null !== $object->paymentType) {
            $data['paymentType'] = $object->paymentType;
        }

        if (null !== $object->paymentInformation) {
            $data['paymentInformation'] = $object->paymentInformation;
        }

        if (null !== $object->extraInfo) {
            $data['extraInfo'] = $object->extraInfo;
        }

        if (null !== $object->email) {
            $data['email'] = $object->email;
        }

        if (null !== $object->organization) {
            $data['organization'] = $object->organization;
        }

        if (null !== $object->membership) {
            // A JSON-encoded list, as in Samsung's examples ("[\"membership1\"]").
            $data['membership'] = json_encode($object->membership, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        }

        if (null !== $object->itineraryInformationList) {
            $data['itineraryInformationList'] = $object->itineraryInformationList;
        }

        if (null !== $object->itinerary) {
            $data['itinerary'] = $object->itinerary;
        }

        if (null !== $object->passengerNameRecord) {
            $data['passengerNameRecord'] = $object->passengerNameRecord;
        }

        if (null !== $object->issuranceStatus) {
            $data['issuranceStatus'] = $object->issuranceStatus;
        }

        if (null !== $object->carSize) {
            $data['carSize'] = $object->carSize;
        }

        if (null !== $object->carModel) {
            $data['carModel'] = $object->carModel;
        }

        if (null !== $object->pickup) {
            $data['pickup'] = $object->pickup;
        }

        if (null !== $object->dropOff) {
            $data['dropOff'] = $object->dropOff;
        }

        if (null !== $object->inclusion) {
            $data['inclusion'] = $object->inclusion;
        }

        if (null !== $object->roomType) {
            $data['roomType'] = $object->roomType;
        }

        if (null !== $object->partySize) {
            $data['partySize'] = $object->partySize;
        }

        if (null !== $object->orderMenu) {
            $data['orderMenu'] = $object->orderMenu;
        }

        if (null !== $object->luggageCount) {
            $data['luggageCount'] = $object->luggageCount;
        }

        if (null !== $object->airport) {
            $data['airport'] = $object->airport;
        }

        if (null !== $object->vehicleNumber) {
            $data['vehicleNumber'] = $object->vehicleNumber;
        }

        if (null !== $object->vehicleType) {
            $data['vehicleType'] = $object->vehicleType;
        }

        if (null !== $object->driverName) {
            $data['driverName'] = $object->driverName;
        }

        if (null !== $object->driverContactNumber) {
            $data['driverContactNumber'] = $object->driverContactNumber;
        }

        if (null !== $object->barcode) {
            $data += SamsungFlatKeys::prefix('barcode', $this->normalizer->normalize($object->barcode, $format, $context));
        }

        if (null !== $object->privacyMode) {
            $data['privacyModeYn'] = $object->privacyMode ? 'Y' : 'N';
        }

        if (null !== $object->startDateDetails) {
            $data += SamsungFlatKeys::dateDetails('startDate', $this->normalizer->normalize($object->startDateDetails, $format, $context), SamsungFlatKeys::DATE_DETAILS);
        }

        if (null !== $object->endDateDetails) {
            $data += SamsungFlatKeys::dateDetails('endDate', $this->normalizer->normalize($object->endDateDetails, $format, $context), SamsungFlatKeys::DATE_DETAILS);
        }

        if (null !== $object->arrival) {
            $data += SamsungFlatKeys::dateDetails('arrival', $this->normalizer->normalize($object->arrival, $format, $context), SamsungFlatKeys::ARRIVAL_DETAILS);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ReservationAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [ReservationAttributes::class => true];
    }
}
