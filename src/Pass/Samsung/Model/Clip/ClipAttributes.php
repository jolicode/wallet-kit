<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Clip;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;

/**
 * Samsung Wallet "Clip (clip)" card attributes.
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/Clip.html
 *
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type ClipAttributesType array{
 *     title: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     mainImg: string,
 *     providerName: string,
 *     startDate: int,
 *     'startDate.zoneId': string,
 *     noticeDesc: string,
 *     subtitle?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     blinkColor?: string,
 *     preventCaptureYn?: string,
 *     noNetworkSupportYn?: string,
 *     'startDate.utcOffset'?: string,
 *     endDate?: int,
 *     'endDate.utcOffset'?: string,
 *     'endDate.zoneId'?: string,
 *     country?: string,
 *     city?: string,
 * }
 */
class ClipAttributes
{
    public function __construct(
        public string $title,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public string $mainImg,
        public string $providerName,
        public int $startDate,
        public string $startDateZoneId,
        public string $noticeDesc,
        public ?string $subtitle = null,
        public ?SamsungImage $logoImage = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?Color $blinkColor = null,
        public ?bool $preventCapture = null,
        public ?bool $noNetworkSupport = null,
        public ?string $startDateUtcOffset = null,
        public ?int $endDate = null,
        public ?string $endDateUtcOffset = null,
        public ?string $endDateZoneId = null,
        public ?string $country = null,
        public ?string $city = null,
    ) {
    }
}
