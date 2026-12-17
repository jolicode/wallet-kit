<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Internal;

use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\CurrencyAmount;

/**
 * Converts Google {@see Money} (micros) to the decimal amounts Apple uses.
 *
 * @internal
 */
final class MoneyHelper
{
    /**
     * Exact decimal string of a Money amount ("12500000" micros → "12.5"); null when the amount is missing or not an integer.
     */
    public static function decimal(?Money $money): ?string
    {
        $micros = $money?->micros;
        if (null === $micros || 1 !== preg_match('/^(-?)(\d+)$/', $micros, $matches)) {
            return null;
        }

        [, $sign, $digits] = $matches;
        $digits = str_pad(ltrim($digits, '0'), 7, '0', \STR_PAD_LEFT);
        $units = substr($digits, 0, -6);
        $fraction = rtrim(substr($digits, -6), '0');
        $decimal = $units . ('' !== $fraction ? '.' . $fraction : '');

        return ('0' === $decimal ? '' : $sign) . $decimal;
    }

    /**
     * Number for an Apple field value (shown with its currencyCode); null when the amount is unusable.
     */
    public static function fieldValue(?Money $money): int|float|null
    {
        $decimal = self::decimal($money);
        if (null === $decimal) {
            return null;
        }

        return str_contains($decimal, '.') ? (float) $decimal : (int) $decimal;
    }

    /**
     * Display text of an amount, with its currency code when known: "12.5 EUR" (Samsung balances).
     */
    public static function text(?Money $money): ?string
    {
        $decimal = self::decimal($money);
        if (null === $decimal) {
            return null;
        }
        $currency = $money?->currencyCode;

        return null !== $currency && '' !== $currency ? $decimal . ' ' . $currency : $decimal;
    }

    public static function currencyAmount(?Money $money): ?CurrencyAmount
    {
        $decimal = self::decimal($money);
        if (null === $decimal || null === $money?->currencyCode || '' === $money->currencyCode) {
            return null;
        }

        return new CurrencyAmount($decimal, $money->currencyCode);
    }
}
