<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Coupon;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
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
 * @phpstan-type CouponAttributesType array{
 *     title: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     issueDate: int,
 *     expiry: int,
 *     mainImg?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     brandName?: string,
 *     noticeDesc?: string,
 *     'barcode.value'?: string,
 *     'barcode.value2'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     balance?: string,
 *     summaryUrl?: string,
 *     editableYn?: string,
 *     deletableYn?: string,
 *     displayRedeemButtonYn?: string,
 *     notificationYn?: string,
 *     preventCaptureYn?: string,
 *     subtitle?: string,
 *     orderId?: string,
 *     addressInputDeadline?: string,
 *     redeemDate?: int,
 *     redeemYn?: string,
 *     extendedFields?: string,
 *     storeInfo?: string,
 *     providerName?: string,
 *     lastUpdatedAt?: int,
 *     userMessage?: string,
 *     sender?: string,
 *     redeemUrl?: string,
 * }
 */
class CouponAttributes
{
    public function __construct(
        public string $title,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public int $issueDate,
        public int $expiry,
        public ?string $mainImg = null,
        public ?SamsungImage $logoImage = null,
        public ?string $brandName = null,
        public ?string $noticeDesc = null,
        public ?SamsungBarcode $barcode = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?string $balance = null,
        public ?string $summaryUrl = null,
        public ?bool $editable = null,
        public ?bool $deletable = null,
        public ?bool $displayRedeemButton = null,
        public ?bool $notification = null,
        public ?bool $preventCapture = null,
        public ?string $subtitle = null,
        public ?string $orderId = null,
        public ?string $addressInputDeadline = null,
        public ?int $redeemDate = null,
        public ?bool $redeem = null,
        public ?string $extendedFields = null,
        public ?string $storeInfo = null,
        public ?string $providerName = null,
        public ?int $lastUpdatedAt = null,
        public ?string $userMessage = null,
        public ?string $sender = null,
        public ?string $redeemUrl = null,
    ) {
    }
}
