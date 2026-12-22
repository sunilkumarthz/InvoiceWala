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

    /** 5400 => 1.5 */
    public static function hours(int $seconds, int $decimals = 2): float
    {
        return round(max(0, $seconds) / 3600, $decimals);
    }

    /** Rounds up to the next whole increment: 61 minutes with a 15-minute increment => 75 minutes. */
    public static function roundUp(int $seconds, int $incrementMinutes): int
    {
        if ($incrementMinutes <= 0 || $seconds <= 0) {
            return max(0, $seconds);
        }
        $step = $incrementMinutes * 60;

        return (int) (ceil($seconds / $step) * $step);
    }
}
