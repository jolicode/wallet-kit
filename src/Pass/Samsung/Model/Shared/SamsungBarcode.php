<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Normalized to flat "barcode.*" (or "serial1.*") keys by the attributes normalizers.
 * Some keys only exist on some card types: pin (gift card), value2 (coupon), interval (ticket, ID card).
 *
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 *
 * @phpstan-type SamsungBarcodeType array{serialType: SerialType, value?: string, value2?: string, ptFormat?: PtFormat, ptSubFormat?: PtSubFormat, pin?: string, errorCorrectionLevel?: string, generationType?: string, interval?: string}
 */
class SamsungBarcode
{
    /**
     * @param string|null $errorCorrectionLevel QR error correction: L, M, Q or H
     * @param string|null $generationType       STATIC (default), TOTP or INTERVAL
     * @param string|null $interval             refresh cadence in milliseconds, required for INTERVAL generation
     */
    public function __construct(
        public SerialTypeEnum $serialType,
        public ?string $value = null,
        public ?PtFormatEnum $ptFormat = null,
        public ?PtSubFormatEnum $ptSubFormat = null,
        public ?string $pin = null,
        public ?string $errorCorrectionLevel = null,
        public ?string $value2 = null,
        public ?string $generationType = null,
        public ?string $interval = null,
        public ?int $visibleFrom = null,
        public ?bool $antiFraudAnimation = null,
        public ?string $secretKeyEncoding = null,
        #[\SensitiveParameter]
        public ?string $secretKey = null,
        public ?string $totpAlgorithm = null,
        public ?int $totpDigits = null,
        public ?int $totpPeriodMillis = null,
    ) {
    }
}
