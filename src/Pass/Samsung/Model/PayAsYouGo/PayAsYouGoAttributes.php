<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\Location;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;

/**
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type PayAsYouGoAttributesType array{
 *     title: string,
 *     noticeDesc: string,
 *     appLinkLogo: string,
 *     appLinkName: string,
 *     appLinkData: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     subtitle1?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     providerName?: string,
 *     holderName?: string,
 *     startDate?: int,
 *     endDate?: int,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     bgImage?: string,
 *     blinkColor?: string,
 *     csInfo?: string,
 *     identifier?: string,
 *     grade?: string,
 *     summaryUrl?: string,
 *     locations?: string,
 *     preventCaptureYn?: string,
 *     authentication?: string,
 *     userVerificationValue?: string,
 *     transactions?: string,
 *     'provision.data'?: string,
 *     'provision.interval'?: string,
 * }
 */
class PayAsYouGoAttributes
{
    /**
     * @param list<Location>|null $locations
     */
    public function __construct(
        public string $title,
        public string $noticeDesc,
        public string $appLinkLogo,
        public string $appLinkName,
        public string $appLinkData,
        public SamsungBarcode $barcode,
        public ?string $subtitle1 = null,
        public ?SamsungImage $logoImage = null,
        public ?string $providerName = null,
        public ?string $holderName = null,
        public ?int $startDate = null,
        public ?int $endDate = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?string $bgImage = null,
        public ?Color $blinkColor = null,
        public ?string $csInfo = null,
        public ?string $identifier = null,
        public ?string $grade = null,
        public ?string $summaryUrl = null,
        public ?array $locations = null,
        public ?bool $preventCapture = null,
        public ?string $authentication = null,
        public ?string $userVerificationValue = null,
        public ?string $transactions = null,
        public ?SamsungProvision $provision = null,
    ) {
    }
}
