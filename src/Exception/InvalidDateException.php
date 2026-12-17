<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

final class InvalidDateException extends \InvalidArgumentException implements WalletKitException
{
    public static function unparsable(string $date, string $where, ?\Throwable $previous = null): self
    {
        return new self(\sprintf('%s: "%s" is not a valid ISO 8601 date-time (for example 2026-06-30T23:59:59+02:00).', $where, $date), 0, $previous);
    }
}
