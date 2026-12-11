<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;

/**
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type BoardingPassAttributesType array{
 *     title: string,
 *     providerName: string,
 *     bgColor: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     providerLogo: string,
 *     'providerLogo.darkUrl': string,
 *     'providerLogo.lightUrl': string,
 *     seatNumber: string,
 *     reservationNumber: string,
 *     user?: string,
 *     vehicleNumber?: string,
 *     seatClass?: string,
 *     departName?: string,
 *     departCode?: string,
 *     departTerminal?: string,
 *     arriveName?: string,
 *     arriveCode?: string,
 *     arriveTerminal?: string,
 *     estimatedOrActualStartDate?: int,
 *     'estimatedOrActualStartDate.utcOffset'?: string,
 *     estimatedOrActualEndDate?: int,
 *     'estimatedOrActualEndDate.utcOffset'?: string,
 *     boardingTime?: int,
 *     'boardingTime.utcOffset'?: string,
 *     gateClosingTime?: int,
 *     'gateClosingTime.utcOffset'?: string,
 *     departGate?: string,
 *     arriveGate?: string,
 *     boardingGroup?: string,
 *     boardingSeqNo?: string,
 *     baggageAllowance?: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     noticeDesc?: string,
 *     preventCaptureYn?: string,
 *     fontColor?: FontColor,
 *     blinkColor?: string,
 *     locations?: string,
 *     groupingId?: string,
 *     orderId?: string,
 *     userType?: string,
 *     transitOperator?: string,
 *     transitClass?: string,
 *     transitFare?: string,
 *     coachNumber?: string,
 *     seatFacing?: string,
 *     boardingPriority?: string,
 *     extraInfo?: string,
 *     csInfo?: string,
 *     displayTSAPreCheckYn?: string,
 *     tsaPreCheckType?: string,
 *     membershipStatusLevel?: string,
 *     membershipStatusText?: string,
 *     membershipNumber?: string,
 *     boardingStatus?: string,
 *     withInfantYn?: string,
 *     itineraryInformation?: string,
 *     'barcode.antiFraudAnimationYn'?: string,
 * }
 */
class BoardingPassAttributes
{
    /**
     * Each date (epoch milliseconds) needs its UTC offset ("UTC+09:00", the local time at the departure or
     * arrival point): the normalizer rejects a date set without it.
     *
     * @param list<Location>|null $locations
     */
    public function __construct(
        public string $title,
        public string $providerName,
        public Color $bgColor,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public SamsungImage $providerLogo,
        public string $seatNumber,
        public string $reservationNumber,
        public ?string $user = null,
        public ?string $vehicleNumber = null,
        public ?string $seatClass = null,
        public ?string $departName = null,
        public ?string $departCode = null,
        public ?string $departTerminal = null,
        public ?string $arriveName = null,
        public ?string $arriveCode = null,
        public ?string $arriveTerminal = null,
        public ?int $estimatedOrActualStartDate = null,
        public ?int $estimatedOrActualEndDate = null,
        public ?int $boardingTime = null,
        public ?int $gateClosingTime = null,
        public ?string $estimatedOrActualStartDateUtcOffset = null,
        public ?string $estimatedOrActualEndDateUtcOffset = null,
        public ?string $boardingTimeUtcOffset = null,
        public ?string $gateClosingTimeUtcOffset = null,
        public ?string $departGate = null,
        public ?string $boardingGroup = null,
        public ?string $boardingSeqNo = null,
        public ?string $baggageAllowance = null,
        public ?SamsungBarcode $barcode = null,
        public ?string $noticeDesc = null,
        public ?bool $preventCapture = null,
        public ?string $arriveGate = null,
        public ?FontColorEnum $fontColor = null,
        public ?Color $blinkColor = null,
        public ?array $locations = null,
        public ?string $groupingId = null,
        public ?string $orderId = null,
        public ?string $userType = null,
        public ?string $transitOperator = null,
        public ?string $transitClass = null,
        public ?string $transitFare = null,
        public ?string $coachNumber = null,
        public ?string $seatFacing = null,
        public ?string $boardingPriority = null,
        public ?string $extraInfo = null,
        public ?string $csInfo = null,
        public ?bool $displayTSAPreCheck = null,
        public ?string $tsaPreCheckType = null,
        public ?string $membershipStatusLevel = null,
        public ?string $membershipStatusText = null,
        public ?string $membershipNumber = null,
        public ?string $boardingStatus = null,
        public ?bool $withInfant = null,
        public ?string $itineraryInformation = null,
    ) {
    }
}
