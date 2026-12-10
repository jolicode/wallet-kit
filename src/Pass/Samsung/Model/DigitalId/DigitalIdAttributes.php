<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\DigitalId;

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
 * @phpstan-type DigitalIdAttributesType array{
 *     title: string,
 *     holderName: string,
 *     identifier: string,
 *     issueDate: int,
 *     providerName: string,
 *     csInfo: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     secondHolderName?: string,
 *     organization?: string,
 *     position?: string,
 *     idNumber?: string,
 *     address?: string,
 *     birthdate?: string,
 *     gender?: string,
 *     classification?: string,
 *     expiry?: int,
 *     issuerName?: string,
 *     extraInfo?: string,
 *     noticeDesc?: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     'barcode.interval'?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     bgImage?: string,
 *     coverImage?: string,
 *     blinkColor?: string,
 *     appLinkLogo?: string,
 *     appLinkName?: string,
 *     appLinkData?: string,
 *     preventCaptureYn?: string,
 *     privacyModeYn?: string,
 *     placeOfLocation?: string,
 *     idPhoto?: string,
 *     contacts?: string,
 *     logoText?: string,
 *     locations?: string,
 *     authentication?: string,
 * }
 */
class DigitalIdAttributes
{
    public function __construct(
        public string $title,
        public string $holderName,
        public string $identifier,
        public int $issueDate,
        public string $providerName,
        public string $csInfo,
        public ?SamsungImage $logoImage = null,
        public ?string $secondHolderName = null,
        public ?string $organization = null,
        public ?string $position = null,
        public ?string $idNumber = null,
        public ?string $address = null,
        public ?string $birthdate = null,
        public ?string $gender = null,
        public ?string $classification = null,
        public ?int $expiry = null,
        public ?string $issuerName = null,
        public ?string $extraInfo = null,
        public ?string $noticeDesc = null,
        public ?SamsungBarcode $barcode = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?string $bgImage = null,
        public ?string $coverImage = null,
        public ?Color $blinkColor = null,
        public ?string $appLinkLogo = null,
        public ?string $appLinkName = null,
        public ?string $appLinkData = null,
        public ?bool $preventCapture = null,
        public ?bool $privacyMode = null,
        public ?string $placeOfLocation = null,
        public ?string $idPhoto = null,
        public ?string $contacts = null,
        public ?string $logoText = null,
        public ?array $locations = null,
        public ?string $authentication = null,
    ) {
    }
}
