<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Generic;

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
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type GenericAttributesType array{
 *     title: string,
 *     providerName: string,
 *     startDate: int,
 *     noticeDesc: string,
 *     mainImg: string,
 *     appLinkLogo?: string,
 *     appLinkName?: string,
 *     appLinkData?: string,
 *     subtitle?: string,
 *     eventId?: string,
 *     groupingId?: string,
 *     endDate?: int,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     coverImage?: string,
 *     bgImage?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     blinkColor?: string,
 *     'serial1.value'?: string,
 *     'serial1.serialType'?: SerialType,
 *     'serial1.ptFormat'?: PtFormat,
 *     'serial1.ptSubFormat'?: PtSubFormat,
 *     'serial1.errorCorrectionLevel'?: string,
 *     'serial2.value'?: string,
 *     'serial2.serialType'?: SerialType,
 *     'serial2.ptFormat'?: PtFormat,
 *     'serial2.ptSubFormat'?: PtSubFormat,
 *     'serial2.errorCorrectionLevel'?: string,
 *     csInfo?: string,
 *     providerViewLink?: string,
 *     locations?: string,
 *     preventCaptureYn?: string,
 *     noNetworkSupportYn?: string,
 *     privacyModeYn?: string,
 *     extendedFields?: string,
 *     text1?: string,
 *     text2?: string,
 *     text3?: string,
 *     text4?: string,
 *     text5?: string,
 *     text6?: string,
 *     text7?: string,
 *     text8?: string,
 *     text9?: string,
 *     text10?: string,
 *     text11?: string,
 *     text12?: string,
 *     image1?: string,
 *     'image1.darkUrl'?: string,
 *     'image1.lightUrl'?: string,
 *     'image1.status'?: string,
 *     'startDate.zoneId'?: string,
 *     'startDate.literalValue'?: string,
 *     'startDate.address'?: string,
 *     'startDate.relativeNotiTime'?: string,
 *     'endDate.zoneId'?: string,
 *     'endDate.literalValue'?: string,
 *     'endDate.address'?: string,
 *     'endDate.relativeNotiTime'?: string,
 * }
 */
class GenericAttributes
{
    /**
     * @param list<Location>|null      $locations
     * @param string|SamsungImage|null $image1           image URL, or a SamsungImage with dark/light variants
     * @param string|null              $image1Status     "image1.status"
     * @param SamsungDateDetails|null  $startDateDetails "startDate.zoneId", "startDate.literalValue", "startDate.address", "startDate.relativeNotiTime"
     * @param SamsungDateDetails|null  $endDateDetails   "endDate.zoneId", "endDate.literalValue", "endDate.address", "endDate.relativeNotiTime"
     */
    public function __construct(
        public string $title,
        public string $providerName,
        public int $startDate,
        public string $noticeDesc,
        public string $mainImg,
        public ?string $appLinkLogo = null,
        public ?string $appLinkName = null,
        public ?string $appLinkData = null,
        public ?string $subtitle = null,
        public ?string $eventId = null,
        public ?string $groupingId = null,
        public ?int $endDate = null,
        public ?SamsungImage $logoImage = null,
        public ?string $coverImage = null,
        public ?string $bgImage = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?Color $blinkColor = null,
        public ?SamsungBarcode $serial1 = null,
        public ?SamsungBarcode $serial2 = null,
        public ?string $csInfo = null,
        public ?string $providerViewLink = null,
        public ?array $locations = null,
        public ?bool $preventCapture = null,
        public ?bool $noNetworkSupport = null,
        public ?bool $privacyMode = null,
        public ?string $extendedFields = null,
        public ?string $text1 = null,
        public ?string $text2 = null,
        public ?string $text3 = null,
        public ?string $text4 = null,
        public ?string $text5 = null,
        public ?string $text6 = null,
        public ?string $text7 = null,
        public ?string $text8 = null,
        public ?string $text9 = null,
        public ?string $text10 = null,
        public ?string $text11 = null,
        public ?string $text12 = null,
        public string|SamsungImage|null $image1 = null,
        public ?string $image1Status = null,
        public ?SamsungDateDetails $startDateDetails = null,
        public ?SamsungDateDetails $endDateDetails = null,
    ) {
    }
}
