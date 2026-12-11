<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey;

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
 * Samsung Wallet "Digital Key (digitalkey)" card attributes.
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/DigitalKeys.html
 *
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 * @phpstan-import-type FontColor from FontColorEnum
 *
 * @phpstan-type DigitalKeyAttributesType array{
 *     title: string,
 *     issueDate: int,
 *     providerName: string,
 *     csInfo: string,
 *     holderName?: string,
 *     userGroup?: string,
 *     identifier?: string,
 *     keyId?: string,
 *     keyStatus?: string,
 *     keyInfo?: string,
 *     expiry?: int,
 *     address?: string,
 *     issuerName?: string,
 *     extraInfo?: string,
 *     noticeDesc?: string,
 *     appLinkLogo?: string,
 *     appLinkName?: string,
 *     appLinkData?: string,
 *     locations?: string,
 *     logoImage?: string,
 *     'logoImage.darkUrl'?: string,
 *     'logoImage.lightUrl'?: string,
 *     logoText?: string,
 *     coverImage?: string,
 *     bgImage?: string,
 *     bgColor?: string,
 *     fontColor?: FontColor,
 *     blinkColor?: string,
 *     privacyModeYn?: string,
 *     preventCaptureYn?: string,
 *     authentication?: string,
 *     'barcode.value'?: string,
 *     'barcode.serialType'?: SerialType,
 *     'barcode.ptFormat'?: PtFormat,
 *     'barcode.ptSubFormat'?: PtSubFormat,
 *     'barcode.errorCorrectionLevel'?: string,
 *     'barcode.interval'?: string,
 *     'provision.data'?: string,
 *     'provision.interval'?: string,
 * }
 */
class DigitalKeyAttributes
{
    /**
     * @param list<Location>|null $locations
     */
    public function __construct(
        public string $title,
        public int $issueDate,
        public string $providerName,
        public string $csInfo,
        public ?string $holderName = null,
        public ?string $userGroup = null,
        public ?string $identifier = null,
        public ?string $keyId = null,
        public ?string $keyStatus = null,
        public ?string $keyInfo = null,
        public ?int $expiry = null,
        public ?string $address = null,
        public ?string $issuerName = null,
        public ?string $extraInfo = null,
        public ?string $noticeDesc = null,
        public ?string $appLinkLogo = null,
        public ?string $appLinkName = null,
        public ?string $appLinkData = null,
        public ?array $locations = null,
        public ?SamsungImage $logoImage = null,
        public ?string $logoText = null,
        public ?string $coverImage = null,
        public ?string $bgImage = null,
        public ?Color $bgColor = null,
        public ?FontColorEnum $fontColor = null,
        public ?Color $blinkColor = null,
        public ?bool $privacyMode = null,
        public ?bool $preventCapture = null,
        public ?string $authentication = null,
        public ?SamsungBarcode $barcode = null,
        public ?SamsungProvision $provision = null,
    ) {
    }
}
