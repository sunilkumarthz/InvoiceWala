<?php

namespace App\Support;

class Money
{
    /** Format a number using Indian digit grouping: 1234567.5 => 12,34,567.50 */
    public static function inr(float|int|string|null $value, int $decimals = 2): string
    {
        $value = (float) $value;
        $fixed = number_format(abs($value), $decimals, '.', '');
        // -0.004 rounds to "0.00", not "-0.00".
        $negative = $value < 0 && (float) $fixed > 0;
        [$int, $dec] = array_pad(explode('.', $fixed), 2, '');

        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest.','.$last3;
        }

        return ($negative ? '-' : '').$int.($decimals > 0 ? '.'.$dec : '');
    }

    /** 75000 => "75,000", 75000.5 => "75,000.50" (drops .00 when whole). */
    public static function short(float|int|string|null $value): string
    {
        $value = round((float) $value, 2);

        return floor($value) == $value ? self::inr($value, 0) : self::inr($value, 2);
    }

    /** Plain amount without grouping, drops .00 when whole: 75000 => "75000". */
    public static function plain(float|int|string|null $value): string
    {
        $value = round((float) $value, 2);

        return floor($value) == $value ? (string) (int) $value : number_format($value, 2, '.', '');
    }

    /** Amount in words using the Indian system (lakh / crore). */
    public static function words(float|int|string|null $amount): string
    {
        $amount = round((float) $amount, 2);
        $prefix = $amount < 0 ? 'Minus ' : '';
        $amount = abs($amount);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        $text = $prefix.($rupees === 0 ? 'Zero' : self::toWords($rupees));
        $text .= ' rupees';
        if ($paise > 0) {
            $text .= ' and '.strtolower(self::toWords($paise)).' paise';
        }

        return ucfirst(strtolower($text)).' only';
    }

    private static function toWords(int $n): string
    {
        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$div, $label]) {
            if ($n >= $div) {
                $count = intdiv($n, $div);
                $parts[] = ($div === 10000000 ? self::toWords($count) : self::twoDigits($count)).' '.$label;
                $n %= $div;
            }
        }
        if ($n > 0) {
            $parts[] = self::twoDigits($n);
        }

        return implode(' ', $parts);
    }

    private static function twoDigits(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        if ($n < 20) {
            return $ones[$n];
        }

        return trim($tens[intdiv($n, 10)].' '.$ones[$n % 10]);
    }
}
