<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Details of a date attribute, normalized to flat keys under the date key:
 * "startDate.zoneId", "startDate.literalValue", "startDate.address"…
 *
 * Not every detail exists on every card type: "relativeNotiTime" only on generic
 * cards, "time" only on the reservation "arrival". The attributes normalizers
 * reject the others.
 *
 * @phpstan-type SamsungDateDetailsType array{time?: int, zoneId?: string, literalValue?: string, address?: string, relativeNotiTime?: string}
 */
class SamsungDateDetails
{
    /**
     * @param string|null $zoneId           IANA time zone, e.g. "Europe/Paris" (max 64 chars)
     * @param string|null $literalValue     time displayed as is, "YYYY-MM-DDThh:mm:ss" (max 32 chars)
     * @param string|null $address          address of the place (max 256 chars), when the time and zone are unknown
     * @param string|null $relativeNotiTime notification time relative to the date, in minutes (generic cards only, max 4 chars)
     * @param int|null    $time             epoch timestamp in milliseconds (reservation "arrival" only)
     */
    public function __construct(
        public ?string $zoneId = null,
        public ?string $literalValue = null,
        public ?string $address = null,
        public ?string $relativeNotiTime = null,
        public ?int $time = null,
    ) {
    }
}
