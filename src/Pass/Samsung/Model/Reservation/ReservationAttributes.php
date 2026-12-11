<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Reservation;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;

/**
 * Samsung Wallet "Reservation (reservation)" card attributes.
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/Reservation.html
 *
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type ReservationAttributesType array{
 *     title: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     mainImg: string,
 *     reservationNumber: string,
 *     fullName: string,
 *     firstName: string,
 *     lastName: string,
 *     phoneNumber: string,
 *     subtitle?: string,
 *     groupingId?: string,
 *     linkingId?: string,
 *     linkingOrder?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     blinkColor?: string,
 *     preventCaptureYn?: string,
 *     noNetworkSupportYn?: string,
 *     providerName?: string,
 *     locations?: string,
 *     csInfo?: string,
 *     summaryUrl?: string,
 *     parentRefId?: string,
 *     startDate?: int,
 *     endDate?: int,
 *     noticeDesc?: string,
 *     agentName?: string,
 *     agentContactNumber?: string,
 *     reservationAmount?: string,
 *     paymentType?: string,
 *     paymentInformation?: string,
 *     extraInfo?: string,
 *     email?: string,
 *     organization?: string,
 *     membership?: string,
 *     itineraryInformationList?: list<array<string, mixed>>,
 *     itinerary?: string,
 *     passengerNameRecord?: string,
 *     issuranceStatus?: string,
 *     carSize?: string,
 *     carModel?: string,
 *     pickup?: string,
 *     dropOff?: string,
 *     inclusion?: string,
 *     roomType?: string,
 *     partySize?: string,
 *     orderMenu?: string,
 *     luggageCount?: string,
 *     airport?: string,
 *     vehicleNumber?: string,
 *     vehicleType?: string,
 *     driverName?: string,
 *     driverContactNumber?: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     privacyModeYn?: string,
 *     'barcode.interval'?: string,
 *     'startDate.zoneId'?: string,
 *     'startDate.literalValue'?: string,
 *     'startDate.address'?: string,
 *     'endDate.zoneId'?: string,
 *     'endDate.literalValue'?: string,
 *     'endDate.address'?: string,
 *     'arrival.time'?: int,
 *     'arrival.zoneId'?: string,
 *     'arrival.literalValue'?: string,
 *     'arrival.address'?: string,
 * }
 */
class ReservationAttributes
{
    /**
     * @param list<Location>|null             $locations
     * @param list<string>|null               $membership               emitted as a JSON string, e.g. "[\"M1\",\"M2\"]"
     * @param list<array<string, mixed>>|null $itineraryInformationList
     * @param SamsungDateDetails|null         $startDateDetails         "startDate.zoneId", "startDate.literalValue", "startDate.address"
     * @param SamsungDateDetails|null         $endDateDetails           "endDate.zoneId", "endDate.literalValue", "endDate.address"
     * @param SamsungDateDetails|null         $arrival                  "arrival.time", "arrival.zoneId", "arrival.literalValue", "arrival.address"
     */
    public function __construct(
        public string $title,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public string $mainImg,
        public string $reservationNumber,
        public string $fullName,
        public string $firstName,
        public string $lastName,
        public string $phoneNumber,
        public ?string $subtitle = null,
        public ?string $groupingId = null,
        public ?string $linkingId = null,
        public ?string $linkingOrder = null,
        public ?SamsungImage $logoImage = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?Color $blinkColor = null,
        public ?bool $preventCapture = null,
        public ?bool $noNetworkSupport = null,
        public ?string $providerName = null,
        public ?array $locations = null,
        public ?string $csInfo = null,
        public ?string $summaryUrl = null,
        public ?string $parentRefId = null,
        public ?int $startDate = null,
        public ?int $endDate = null,
        public ?string $noticeDesc = null,
        public ?string $agentName = null,
        public ?string $agentContactNumber = null,
        public ?string $reservationAmount = null,
        public ?string $paymentType = null,
        public ?string $paymentInformation = null,
        public ?string $extraInfo = null,
        public ?string $email = null,
        public ?string $organization = null,
        public ?array $membership = null,
        public ?array $itineraryInformationList = null,
        public ?string $itinerary = null,
        public ?string $passengerNameRecord = null,
        public ?string $issuranceStatus = null,
        public ?string $carSize = null,
        public ?string $carModel = null,
        public ?string $pickup = null,
        public ?string $dropOff = null,
        public ?string $inclusion = null,
        public ?string $roomType = null,
        public ?string $partySize = null,
        public ?string $orderMenu = null,
        public ?string $luggageCount = null,
        public ?string $airport = null,
        public ?string $vehicleNumber = null,
        public ?string $vehicleType = null,
        public ?string $driverName = null,
        public ?string $driverContactNumber = null,
        public ?SamsungBarcode $barcode = null,
        public ?bool $privacyMode = null,
        public ?SamsungDateDetails $startDateDetails = null,
        public ?SamsungDateDetails $endDateDetails = null,
        public ?SamsungDateDetails $arrival = null,
    ) {
    }
}
