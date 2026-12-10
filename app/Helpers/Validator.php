<?php
declare(strict_types=1);

namespace App\Helpers;

/** Input validation helpers. Each returns an error message or null. */
final class Validator
{
    /** Request-level counter: how many checks ran (Week 14 demo, display only). */
    public static int $checksRun = 0;

    public static function required(string $value, string $label): ?string
    {
        self::$checksRun++;
        return trim($value) === '' ? "$label is required." : null;
    }

    /** Digits only, with +63 / 63 written as 0 (639171234567 and 09171234567 are the same number). */
    public static function normalizePhone(string $value): string
    {
        $digits = (string) preg_replace('/\D/', '', $value);
        if (strlen($digits) === 12 && str_starts_with($digits, '63')) {
            return '0' . substr($digits, 2);
        }
        return $digits;
    }

    public static function phone(string $value): ?string
    {
        self::$checksRun++;
        return preg_match('/^09\d{9}$/', self::normalizePhone($value))
            ? null
            : 'Phone must be a Philippine mobile number, e.g. 09171234567.';
    }

    public static function maxLength(string $value, int $max, string $label): ?string
    {
        self::$checksRun++;
        return mb_strlen($value) > $max ? "$label must be $max characters or fewer." : null;
    }

    public static function amount(float $value, string $label): ?string
    {
        self::$checksRun++;
        return $value <= 0 ? "$label must be greater than zero." : null;
    }

    /** Drop null entries so callers can pass many checks at once. */
    public static function collect(?string ...$errors): array
    {
        return array_values(array_filter($errors, static fn ($e) => $e !== null));
    }
}
