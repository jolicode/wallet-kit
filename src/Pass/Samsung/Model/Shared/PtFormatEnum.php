<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Presentation format (barcode.ptFormat).
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/BarcodeAndQRCodePresentation.html
 *
 * @phpstan-type PtFormat 'BARCODE'|'BARCODESERIAL'|'SERIAL'|'DUALSERIAL'|'DUALBARCODE'|'DUALBARCODESERIAL'|'BARCODEPIN'|'QRCODE'|'QRCODESERIAL'
 */
enum PtFormatEnum: string
{
    case BARCODE = 'BARCODE';
    case BARCODE_SERIAL = 'BARCODESERIAL';
    case SERIAL = 'SERIAL';
    case DUAL_SERIAL = 'DUALSERIAL';
    case DUAL_BARCODE = 'DUALBARCODE';
    case DUAL_BARCODE_SERIAL = 'DUALBARCODESERIAL';
    case BARCODE_PIN = 'BARCODEPIN';
    case QRCODE = 'QRCODE';
    case QRCODE_SERIAL = 'QRCODESERIAL';
}
