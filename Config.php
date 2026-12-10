<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Class-wide configuration. Static properties are fine here because the
 * values are read-only settings loaded once per request (Week 14).
 * Business data (sales, customers, transaction numbers) is NEVER kept in
 * static properties; it always comes from MySQL.
 */
final class Config
{
    private static array $settings = [];

    public static function load(string $file): void
    {
        self::$settings = require $file;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$settings[$key] ?? $default;
    }
}
