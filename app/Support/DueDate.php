<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Default payment due date: one week after the invoice date.
 * A due date that lands on a Saturday or Sunday moves to the following Monday.
 */
class DueDate
{
    public const DAYS = 7;

    public static function from(CarbonInterface|string|null $invoiceDate = null): Carbon
    {
        $due = Carbon::parse($invoiceDate ?? Carbon::today())->startOfDay()->addDays(self::DAYS);

        return match ($due->dayOfWeekIso) {
            6 => $due->addDays(2), // Saturday -> Monday
            7 => $due->addDay(),   // Sunday -> Monday
            default => $due,
        };
    }
}
