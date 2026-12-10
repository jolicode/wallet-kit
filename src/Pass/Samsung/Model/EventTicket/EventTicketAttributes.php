<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\EventTicket;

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
 * @phpstan-type EventTicketAttributesType array{
 *     title: string,
 *     providerName: string,
 *     issueDate: int,
 *     reservationNumber: string,
 *     startDate: int,
 *     noticeDesc: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     mainImg?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     endDate?: int,
 *     holderName?: string,
 *     grade?: string,
 *     seatNumber?: string,
 *     entrance?: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     'barcode.interval'?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     locations?: string,
 *     preventCaptureYn?: string,
 *     noNetworkSupportYn?: string,
 *     reactivatableYn?: string,
 *     eventId?: string,
 *     groupingId?: string,
 *     orderId?: string,
 *     subtitle1?: string,
 *     wideImage?: string,
 *     classification?: string,
 *     idPhoto?: string,
 *     seatClass?: string,
 *     seatLayoutImage?: string,
 *     user?: string,
 *     certification?: string,
 *     displayRedeemButtonYn?: string,
 *     person1?: string,
 *     extendedFields?: string,
 *     csInfo?: string,
 *     privacyModeYn?: string,
 *     blinkColor?: string,
 *     providerViewLink?: string,
 *     selectorId?: string,
 * }
 */
class EventTicketAttributes
{
    /**
     * @param list<Location>|null $locations
     */
    public function __construct(
        public string $title,
        public string $providerName,
        public int $issueDate,
        public string $reservationNumber,
        public int $startDate,
        public string $noticeDesc,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public ?string $mainImg = null,
        public ?SamsungImage $logoImage = null,
        public ?int $endDate = null,
        public ?string $holderName = null,
        public ?string $grade = null,
        public ?string $seatNumber = null,
        public ?string $entrance = null,
        public ?SamsungBarcode $barcode = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?array $locations = null,
        public ?bool $preventCapture = null,
        public ?bool $noNetworkSupport = null,
        public ?bool $reactivatable = null,
        public ?string $eventId = null,
        public ?string $groupingId = null,
        public ?string $orderId = null,
        public ?string $subtitle1 = null,
        public ?string $wideImage = null,
        public ?string $classification = null,
        public ?string $idPhoto = null,
        public ?string $seatClass = null,
        public ?string $seatLayoutImage = null,
        public ?string $user = null,
        public ?string $certification = null,
        public ?bool $displayRedeemButton = null,
        public ?string $person1 = null,
        public ?string $extendedFields = null,
        public ?string $csInfo = null,
        public ?bool $privacyMode = null,
        public ?Color $blinkColor = null,
        public ?string $providerViewLink = null,
        public ?string $selectorId = null,
    ) {
    }
}
