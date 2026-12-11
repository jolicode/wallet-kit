<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\EventTicket;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;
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
 *     'barcode.visibleFrom'?: int,
 *     'idPhoto.format'?: string,
 *     'idPhoto.status'?: string,
 *     'provision.data'?: string,
 *     'provision.interval'?: string,
 *     'relCoupon1.title'?: string,
 *     'relCoupon1.subtitle'?: string,
 *     'relCoupon1.providerName'?: string,
 *     'relCoupon1.imageFileSrc'?: string,
 *     'relCoupon1.noticeDescription'?: string,
 *     'relCoupon1.notificationTime'?: int,
 *     'relCoupon1.value'?: string,
 *     'relCoupon1.serialType'?: SerialType,
 *     'relCoupon1.ptFormat'?: PtFormat,
 *     'relCoupon1.ptSubFormat'?: PtSubFormat,
 *     'relCoupon1.errorCorrectionLevel'?: string,
 *     'relCoupon2.title'?: string,
 *     'relCoupon2.subtitle'?: string,
 *     'relCoupon2.providerName'?: string,
 *     'relCoupon2.imageFileSrc'?: string,
 *     'relCoupon2.noticeDescription'?: string,
 *     'relCoupon2.notificationTime'?: int,
 *     'relCoupon2.value'?: string,
 *     'relCoupon2.serialType'?: SerialType,
 *     'relCoupon2.ptFormat'?: PtFormat,
 *     'relCoupon2.ptSubFormat'?: PtSubFormat,
 *     'relCoupon2.errorCorrectionLevel'?: string,
 *     'relCoupon3.title'?: string,
 *     'relCoupon3.subtitle'?: string,
 *     'relCoupon3.providerName'?: string,
 *     'relCoupon3.imageFileSrc'?: string,
 *     'relCoupon3.noticeDescription'?: string,
 *     'relCoupon3.notificationTime'?: int,
 *     'relCoupon3.value'?: string,
 *     'relCoupon3.serialType'?: SerialType,
 *     'relCoupon3.ptFormat'?: PtFormat,
 *     'relCoupon3.ptSubFormat'?: PtSubFormat,
 *     'relCoupon3.errorCorrectionLevel'?: string,
 *     'startDate.zoneId'?: string,
 *     'startDate.literalValue'?: string,
 *     'startDate.address'?: string,
 *     'endDate.zoneId'?: string,
 *     'endDate.literalValue'?: string,
 *     'endDate.address'?: string,
 * }
 */
class EventTicketAttributes
{
    public const int MAX_RELATED_COUPONS = 3;

    /**
     * @param list<Location>|null             $locations
     * @param string|SamsungFile|null         $idPhoto          Base64 photo, or a SamsungFile carrying its format/status
     * @param list<SamsungRelatedCoupon>|null $relatedCoupons   at most 3, emitted as "relCoupon1.*" to "relCoupon3.*"
     * @param SamsungDateDetails|null         $startDateDetails "startDate.zoneId", "startDate.literalValue", "startDate.address"
     * @param SamsungDateDetails|null         $endDateDetails   "endDate.zoneId", "endDate.literalValue", "endDate.address"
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
        public string|SamsungFile|null $idPhoto = null,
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
        public ?SamsungProvision $provision = null,
        public ?array $relatedCoupons = null,
        public ?SamsungDateDetails $startDateDetails = null,
        public ?SamsungDateDetails $endDateDetails = null,
    ) {
    }
}
