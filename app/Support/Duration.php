<?php

namespace App\Support;

class Duration
{
    /** 5400 => "1:30" (hours:minutes, the usual timesheet format). */
    public static function clock(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);

        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Hours and minutes, including a dot as a keypad separator. 34:60 becomes 35:00. */
    public static function parseClock(string $value): ?int
    {
        if (! preg_match('/\A([0-9]{1,5})(?:[:.]([0-9]{2}))?\z/', $value, $parts)) {
            return null;
        }

        return (int) $parts[1] * 3600 + (int) ($parts[2] ?? 0) * 60;
    }

    /** 5400 => 1.5 */
    public static function hours(int $seconds, int $decimals = 2): float
    {
        return round(max(0, $seconds) / 3600, $decimals);
    }
}
