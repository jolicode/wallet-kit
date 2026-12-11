<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\EventTicket;

use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;

/**
 * A coupon attached to an event ticket. Normalized to flat "relCoupon{i}.*" keys
 * (i: 1 to 3) by the event ticket normalizer.
 *
 * @phpstan-import-type SerialType from SerialTypeEnum
 * @phpstan-import-type PtFormat from PtFormatEnum
 * @phpstan-import-type PtSubFormat from PtSubFormatEnum
 *
 * @phpstan-type SamsungRelatedCouponType array{
 *     title: string,
 *     subtitle?: string,
 *     providerName?: string,
 *     imageFileSrc?: string,
 *     noticeDescription?: string,
 *     notificationTime?: int,
 *     value?: string,
 *     serialType?: SerialType,
 *     ptFormat?: PtFormat,
 *     ptSubFormat?: PtSubFormat,
 *     errorCorrectionLevel?: string,
 * }
 */
class SamsungRelatedCoupon
{
    /**
     * @param int|null    $notificationTime     epoch timestamp in milliseconds
     * @param string|null $errorCorrectionLevel QR error correction: L, M, Q or H
     */
    public function __construct(
        public string $title,
        public ?string $subtitle = null,
        public ?string $providerName = null,
        public ?string $imageFileSrc = null,
        public ?string $noticeDescription = null,
        public ?int $notificationTime = null,
        public ?string $value = null,
        public ?SerialTypeEnum $serialType = null,
        public ?PtFormatEnum $ptFormat = null,
        public ?PtSubFormatEnum $ptSubFormat = null,
        public ?string $errorCorrectionLevel = null,
    ) {
    }
}
