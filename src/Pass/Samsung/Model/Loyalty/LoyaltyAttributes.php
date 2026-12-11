<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Loyalty;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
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
 * @phpstan-type LoyaltyAttributesType array{
 *     title: string,
 *     providerName: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     startDate?: int,
 *     endDate?: int,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     bgImage?: string,
 *     blinkColor?: string,
 *     noticeDesc?: string,
 *     csInfo?: string,
 *     merchantId?: string,
 *     merchantName?: string,
 *     amount?: string,
 *     balance?: string,
 *     summaryUrl?: string,
 *     locations?: string,
 *     preventCaptureYn?: string,
 *     user?: string,
 *     eventId?: string,
 *     groupingId?: string,
 *     orderId?: string,
 *     subtitle1?: string,
 *     extendedFields?: string,
 *     level?: string,
 *     idPhoto?: string,
 *     selectorId?: string,
 *     'idPhoto.format'?: string,
 *     'idPhoto.status'?: string,
 *     'provision.data'?: string,
 *     'provision.interval'?: string,
 * }
 */
class LoyaltyAttributes
{
    /**
     * @param list<Location>|null     $locations
     * @param string|SamsungFile|null $idPhoto   Base64 photo, or a SamsungFile carrying its format/status
     */
    public function __construct(
        public string $title,
        public string $providerName,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public ?SamsungImage $logoImage = null,
        public ?int $startDate = null,
        public ?int $endDate = null,
        public ?SamsungBarcode $barcode = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?string $bgImage = null,
        public ?Color $blinkColor = null,
        public ?string $noticeDesc = null,
        public ?string $csInfo = null,
        public ?string $merchantId = null,
        public ?string $merchantName = null,
        public ?string $amount = null,
        public ?string $balance = null,
        public ?string $summaryUrl = null,
        public ?array $locations = null,
        public ?bool $preventCapture = null,
        public ?string $user = null,
        public ?string $eventId = null,
        public ?string $groupingId = null,
        public ?string $orderId = null,
        public ?string $subtitle1 = null,
        public ?string $extendedFields = null,
        public ?string $level = null,
        public string|SamsungFile|null $idPhoto = null,
        public ?string $selectorId = null,
        public ?SamsungProvision $provision = null,
    ) {
    }
}
