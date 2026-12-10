<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Barcode encoding (barcode.ptSubFormat). Supported formats vary by card type.
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/BarcodeAndQRCodePresentation.html
 *
 * @phpstan-type PtSubFormat 'CODABAR'|'CODE_39'|'CODE_93'|'CODE_128'|'EAN_8'|'EAN_13'|'ITF'|'RSS_14'|'RSS_EXPANDED'|'UPC_A'|'UPC_E'|'UPC_EAN_EXTENSION'|'QR_CODE'|'AZTEC'|'DATA_MATRIX'|'MAXICODE'|'PDF_417'
 */
enum PtSubFormatEnum: string
{
    case CODABAR = 'CODABAR';
    case CODE_39 = 'CODE_39';
    case CODE_93 = 'CODE_93';
    case CODE_128 = 'CODE_128';
    case EAN_8 = 'EAN_8';
    case EAN_13 = 'EAN_13';
    case ITF = 'ITF';
    case RSS_14 = 'RSS_14';
    case RSS_EXPANDED = 'RSS_EXPANDED';
    case UPC_A = 'UPC_A';
    case UPC_E = 'UPC_E';
    case UPC_EAN_EXTENSION = 'UPC_EAN_EXTENSION';
    case QR_CODE = 'QR_CODE';
    case AZTEC = 'AZTEC';
    case DATA_MATRIX = 'DATA_MATRIX';
    case MAXICODE = 'MAXICODE';
    case PDF_417 = 'PDF_417';
}
