<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * @phpstan-type BarcodeFormat 'PKBarcodeFormatQR'|'PKBarcodeFormatPDF417'|'PKBarcodeFormatAztec'|'PKBarcodeFormatCode128'|'PKBarcodeFormatCode39'|'PKBarcodeFormatCodabar'|'PKBarcodeFormatEAN13'|'PKBarcodeFormatI2of5'
 */
enum BarcodeFormatEnum: string
{
    case QR = 'PKBarcodeFormatQR';
    case PDF417 = 'PKBarcodeFormatPDF417';
    case AZTEC = 'PKBarcodeFormatAztec';
    case CODE_128 = 'PKBarcodeFormatCode128';
    case CODE_39 = 'PKBarcodeFormatCode39';
    case CODABAR = 'PKBarcodeFormatCodabar';
    case EAN_13 = 'PKBarcodeFormatEAN13';
    /** Interleaved 2 of 5. */
    case I2OF5 = 'PKBarcodeFormatI2of5';
}
