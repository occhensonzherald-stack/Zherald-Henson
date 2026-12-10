<?php
declare(strict_types=1);

namespace App\Helpers;

final class DateFormatter
{
    public static function date(string $value): string
    {
        return date('M j, Y', strtotime($value));
    }

    public static function time(string $value): string
    {
        return date('g:i A', strtotime($value));
    }

    public static function dateTime(string $value): string
    {
        return date('M j, Y g:i A', strtotime($value));
    }

    /** 75 -> "1 hr 15 min". */
    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return trim(($h ? $h . ' hr ' : '') . ($m ? $m . ' min' : ''));
    }

    /** "12 min ago" style label for job cards. */
    public static function ago(string $value): string
    {
        $minutes = (int) floor((time() - strtotime($value)) / 60);
        return match (true) {
            $minutes < 1   => 'just now',
            $minutes < 60  => $minutes . ' min ago',
            $minutes < 1440 => floor($minutes / 60) . ' hr ago',
            default        => self::date($value),
        };
    }
}
