<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Internal;

use Jolicode\WalletKit\Pass\Apple\Model\Barcode as AppleBarcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;

final class SamsungBarcodeMapper
{
    /**
     * @param list<AppleBarcode> $appleBarcodes
     */
    public static function fromFirstAppleBarcode(array $appleBarcodes): ?SamsungBarcode
    {
        if ([] === $appleBarcodes) {
            return null;
        }

        return self::fromAppleBarcode($appleBarcodes[0]);
    }

    public static function fromAppleBarcode(AppleBarcode $barcode): SamsungBarcode
    {
        [$serialType, $ptFormat, $ptSubFormat] = match ($barcode->format) {
            BarcodeFormatEnum::QR => [SerialTypeEnum::QRCODE, PtFormatEnum::QRCODE, PtSubFormatEnum::QR_CODE],
            BarcodeFormatEnum::PDF417 => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::PDF_417],
            BarcodeFormatEnum::AZTEC => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::AZTEC],
            BarcodeFormatEnum::CODE_128 => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::CODE_128],
            BarcodeFormatEnum::CODE_39 => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::CODE_39],
            BarcodeFormatEnum::CODABAR => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::CODABAR],
            BarcodeFormatEnum::EAN_13 => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::EAN_13],
            BarcodeFormatEnum::I2OF5 => [SerialTypeEnum::BARCODE, PtFormatEnum::BARCODE, PtSubFormatEnum::ITF],
        };

        return new SamsungBarcode(
            serialType: $serialType,
            value: $barcode->message,
            ptFormat: $ptFormat,
            ptSubFormat: $ptSubFormat,
        );
    }

    /**
     * Serial-number-only presentation, used when the pass has a number but no barcode.
     */
    public static function serialNumber(string $value, ?string $pin = null): SamsungBarcode
    {
        return new SamsungBarcode(
            serialType: SerialTypeEnum::SERIAL_NUMBER,
            value: $value,
            ptFormat: PtFormatEnum::SERIAL,
            pin: $pin,
        );
    }
}
