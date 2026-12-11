<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\BoardingPass;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type BoardingPassAttributesType from BoardingPassAttributes
 */
class BoardingPassAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param BoardingPassAttributes $object
     * @param array<string, mixed>   $context
     *
     * @return BoardingPassAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'providerName' => $object->providerName,
            'bgColor' => $object->bgColor->hex(),
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
        ];

        $data += SamsungFlatKeys::prefix('providerLogo', $this->normalizer->normalize($object->providerLogo, $format, $context));
        $data['seatNumber'] = $object->seatNumber;
        $data['reservationNumber'] = $object->reservationNumber;

        if (null !== $object->user) {
            $data['user'] = $object->user;
        }

        if (null !== $object->vehicleNumber) {
            $data['vehicleNumber'] = $object->vehicleNumber;
        }

        if (null !== $object->seatClass) {
            $data['seatClass'] = $object->seatClass;
        }

        if (null !== $object->departName) {
            $data['departName'] = $object->departName;
        }

        if (null !== $object->departCode) {
            $data['departCode'] = $object->departCode;
        }

        if (null !== $object->departTerminal) {
            $data['departTerminal'] = $object->departTerminal;
        }

        if (null !== $object->arriveName) {
            $data['arriveName'] = $object->arriveName;
        }

        if (null !== $object->arriveCode) {
            $data['arriveCode'] = $object->arriveCode;
        }

        if (null !== $object->arriveTerminal) {
            $data['arriveTerminal'] = $object->arriveTerminal;
        }

        $data += self::dateWithUtcOffset('estimatedOrActualStartDate', $object->estimatedOrActualStartDate, $object->estimatedOrActualStartDateUtcOffset);
        $data += self::dateWithUtcOffset('estimatedOrActualEndDate', $object->estimatedOrActualEndDate, $object->estimatedOrActualEndDateUtcOffset);
        $data += self::dateWithUtcOffset('boardingTime', $object->boardingTime, $object->boardingTimeUtcOffset);
        $data += self::dateWithUtcOffset('gateClosingTime', $object->gateClosingTime, $object->gateClosingTimeUtcOffset);

        if (null !== $object->departGate) {
            $data['departGate'] = $object->departGate;
        }

        if (null !== $object->arriveGate) {
            $data['arriveGate'] = $object->arriveGate;
        }

        if (null !== $object->boardingGroup) {
            $data['boardingGroup'] = $object->boardingGroup;
        }

        if (null !== $object->boardingSeqNo) {
            $data['boardingSeqNo'] = $object->boardingSeqNo;
        }

        if (null !== $object->baggageAllowance) {
            $data['baggageAllowance'] = $object->baggageAllowance;
        }

        if (null !== $object->barcode) {
            $data += SamsungFlatKeys::prefix('barcode', $this->normalizer->normalize($object->barcode, $format, $context));
        }

        if (null !== $object->noticeDesc) {
            $data['noticeDesc'] = $object->noticeDesc;
        }

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->fontColor) {
            $data['fontColor'] = $object->fontColor->value;
        }

        if (null !== $object->blinkColor) {
            $data['blinkColor'] = $object->blinkColor->hex();
        }

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = SamsungFlatKeys::locations($locations);
        }

        if (null !== $object->groupingId) {
            $data['groupingId'] = $object->groupingId;
        }

        if (null !== $object->orderId) {
            $data['orderId'] = $object->orderId;
        }

        if (null !== $object->userType) {
            $data['userType'] = $object->userType;
        }

        if (null !== $object->transitOperator) {
            $data['transitOperator'] = $object->transitOperator;
        }

        if (null !== $object->transitClass) {
            $data['transitClass'] = $object->transitClass;
        }

        if (null !== $object->transitFare) {
            $data['transitFare'] = $object->transitFare;
        }

        if (null !== $object->coachNumber) {
            $data['coachNumber'] = $object->coachNumber;
        }

        if (null !== $object->seatFacing) {
            $data['seatFacing'] = $object->seatFacing;
        }

        if (null !== $object->boardingPriority) {
            $data['boardingPriority'] = $object->boardingPriority;
        }

        if (null !== $object->extraInfo) {
            $data['extraInfo'] = $object->extraInfo;
        }

        if (null !== $object->csInfo) {
            $data['csInfo'] = $object->csInfo;
        }

        if (null !== $object->displayTSAPreCheck) {
            $data['displayTSAPreCheckYn'] = $object->displayTSAPreCheck ? 'Y' : 'N';
        }

        if (null !== $object->tsaPreCheckType) {
            $data['tsaPreCheckType'] = $object->tsaPreCheckType;
        }

        if (null !== $object->membershipStatusLevel) {
            $data['membershipStatusLevel'] = $object->membershipStatusLevel;
        }

        if (null !== $object->membershipStatusText) {
            $data['membershipStatusText'] = $object->membershipStatusText;
        }

        if (null !== $object->membershipNumber) {
            $data['membershipNumber'] = $object->membershipNumber;
        }

        if (null !== $object->boardingStatus) {
            $data['boardingStatus'] = $object->boardingStatus;
        }

        if (null !== $object->withInfant) {
            $data['withInfantYn'] = $object->withInfant ? 'Y' : 'N';
        }

        if (null !== $object->itineraryInformation) {
            $data['itineraryInformation'] = $object->itineraryInformation;
        }

        return $data;
    }

    /**
     * Samsung requires "<key>.utcOffset" whenever "<key>" is sent.
     *
     * @return array<string, int|string>
     */
    private static function dateWithUtcOffset(string $key, ?int $date, ?string $utcOffset): array
    {
        if (null === $date) {
            return [];
        }
        if (null === $utcOffset || '' === $utcOffset) {
            throw new InvalidPayloadException(\sprintf('Samsung Wallet boarding passes require "%1$s.utcOffset" when "%1$s" is set.', $key));
        }

        return [$key => $date, $key . '.utcOffset' => $utcOffset];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof BoardingPassAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [BoardingPassAttributes::class => true];
    }
}
