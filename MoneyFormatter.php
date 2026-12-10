<?php
declare(strict_types=1);

namespace App\Helpers;

/** Philippine peso formatting and centavo-safe comparison helpers (static, no object state). */
final class MoneyFormatter
{
    public const CURRENCY_SYMBOL = '₱';

    public static function format(float $amount): string
    {
        return self::CURRENCY_SYMBOL . number_format($amount, 2);
    }

    /** Round to centavos so totals never carry floating point noise. */
    public static function round(float $amount): float
    {
        return round($amount, 2);
    }

    /** Whole centavos. All money comparisons use this, never == on floats. */
    public static function cents(float|string|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
