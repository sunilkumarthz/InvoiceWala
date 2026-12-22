<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class InvoiceNumber
{
    /**
     * Tokens: {N} plain counter, {NN}/{NNN}/{NNNN} zero padded counter,
     * {FY} short financial year (26-27), {FYFULL} long financial year (2026-27),
     * {YYYY} year, {MM} month.
     */
    public static function format(string $pattern, int $counter, CarbonInterface|string|null $date = null): string
    {
        $date = $date ? Carbon::parse($date) : Carbon::today();
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        $out = strtr($pattern, [
            '{FYFULL}' => $start.'-'.substr((string) ($start + 1), -2),
            '{FY}' => substr((string) $start, -2).'-'.substr((string) ($start + 1), -2),
            '{YYYY}' => (string) $date->year,
            '{MM}' => $date->format('m'),
        ]);

        return preg_replace_callback('/\{(N+)\}/', fn ($m) => str_pad((string) $counter, strlen($m[1]), '0', STR_PAD_LEFT), $out);
    }
}
