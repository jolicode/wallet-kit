<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * Either a single relevant {@see $date} or a {@see $startDate}/{@see $endDate} interval (ISO 8601 strings).
 *
 * @phpstan-type RelevantDateType array{date?: string, startDate?: string, endDate?: string}
 */
class RelevantDate
{
    public function __construct(
        public ?string $startDate = null,
        public ?string $endDate = null,
        public ?string $date = null,
    ) {
        $hasInterval = null !== $startDate || null !== $endDate;
        if (null !== $date && $hasInterval) {
            throw new InvalidPayloadException('RelevantDate takes either "date" or "startDate"/"endDate", not both.');
        }
        if (null === $date && (null === $startDate || null === $endDate)) {
            throw new InvalidPayloadException('RelevantDate requires "date", or both "startDate" and "endDate".');
        }
    }

    public static function at(string $date): self
    {
        return new self(date: $date);
    }

    public static function between(string $startDate, string $endDate): self
    {
        return new self(startDate: $startDate, endDate: $endDate);
    }
}
