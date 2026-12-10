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
    ) {
    }
}
