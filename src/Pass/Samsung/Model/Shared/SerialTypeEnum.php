<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Presentation type (barcode.serialType).
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/BarcodeAndQRCodePresentation.html
 *
 * @phpstan-type SerialType 'SERIALNUMBER'|'BARCODE'|'QRCODE'|'SHIPPING'|'CALLORDER'|'URL'
 */
enum SerialTypeEnum: string
{
    case SERIAL_NUMBER = 'SERIALNUMBER';
    case BARCODE = 'BARCODE';
    case QRCODE = 'QRCODE';
    case SHIPPING = 'SHIPPING';
    case CALL_ORDER = 'CALLORDER';
    case URL = 'URL';
}
