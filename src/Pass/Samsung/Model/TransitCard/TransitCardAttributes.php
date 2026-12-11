<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\TransitCard;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;

/**
 * Samsung Wallet "Transit Card (transitcard)" card attributes.
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/TransitCard.html
 *
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type TransitCardAttributesType array{
 *     title: string,
 *     providerName: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     groupingId?: string,
 *     orderId?: string,
 *     subtitle1?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     startDate?: int,
 *     endDate?: int,
 *     user?: string,
 *     userType?: string,
 *     issueDate?: int,
 *     transitFare?: string,
 *     departureName?: string,
 *     arrivalName?: string,
 *     seatNumber?: string,
 *     passengerCount?: string,
 *     totalTrips?: string,
 *     remainingTrips?: string,
 *     transitClass?: string,
 *     transactions?: string,
 *     identifier?: string,
 *     routeInformation?: string,
 *     locations?: string,
 *     noticeDesc?: string,
 *     csInfo?: string,
 *     bgImage?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     blinkColor?: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     merchantId?: string,
 *     merchantName?: string,
 *     balance?: string,
 *     summaryUrl?: string,
 *     'barcode.generationType'?: string,
 *     'barcode.interval'?: string,
 *     'barcode.secretKey'?: string,
 *     'barcode.secretKeyEncoding'?: string,
 *     'barcode.totpAlgorithm'?: string,
 *     'barcode.totpDigits'?: int,
 *     'barcode.totpPeriodMillis'?: int,
 * }
 */
class TransitCardAttributes
{
    /**
     * @param list<Location>|null $locations
     */
    public function __construct(
        public string $title,
        public string $providerName,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public ?string $groupingId = null,
        public ?string $orderId = null,
        public ?string $subtitle1 = null,
        public ?SamsungImage $logoImage = null,
        public ?int $startDate = null,
        public ?int $endDate = null,
        public ?string $user = null,
        public ?string $userType = null,
        public ?int $issueDate = null,
        public ?string $transitFare = null,
        public ?string $departureName = null,
        public ?string $arrivalName = null,
        public ?string $seatNumber = null,
        public ?string $passengerCount = null,
        public ?string $totalTrips = null,
        public ?string $remainingTrips = null,
        public ?string $transitClass = null,
        public ?string $transactions = null,
        public ?string $identifier = null,
        public ?string $routeInformation = null,
        public ?array $locations = null,
        public ?string $noticeDesc = null,
        public ?string $csInfo = null,
        public ?string $bgImage = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?Color $blinkColor = null,
        public ?SamsungBarcode $barcode = null,
        public ?string $merchantId = null,
        public ?string $merchantName = null,
        public ?string $balance = null,
        public ?string $summaryUrl = null,
    ) {
    }
}
