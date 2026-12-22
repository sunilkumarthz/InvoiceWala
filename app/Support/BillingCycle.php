<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A monthly billing period that starts on a fixed day of the month.
 *
 * Day 1 gives calendar months (1 Nov – 30 Nov). Day 24 gives 24 Nov – 23 Dec, then 24 Dec – 23 Jan,
 * so periods never overlap and no day is billed twice.
 */
class BillingCycle
{
    /** Latest start day offered. Every month has a 28th, so a cycle never skips a month. */
    public const MAX_DAY = 28;

    private function __construct(
        public readonly int $day,
        public readonly Carbon $start,
        public readonly Carbon $end,
    ) {}

    /** The cycle that contains $date (today when null). $start and $end are both inside the cycle. */
    public static function containing(mixed $day, CarbonInterface|string|null $date = null): self
    {
        $day = self::day($day);
        $date = Carbon::parse($date ?? Carbon::today())->startOfDay();
        $start = $date->day >= $day
            ? $date->copy()->day($day)
            : $date->copy()->startOfMonth()->subMonth()->day($day);

        return new self($day, $start, $start->copy()->addMonthNoOverflow()->subDay());
    }

    /** A valid start day: anything outside 1–28 becomes the nearest valid day. */
    public static function day(mixed $day): int
    {
        return min(self::MAX_DAY, max(1, (int) $day));
    }

    public function previous(): self
    {
        return self::containing($this->day, $this->start->copy()->subDay());
    }

    public function next(): self
    {
        return self::containing($this->day, $this->end->copy()->addDay());
    }

    /** True when the dates are exactly this cycle. */
    public function matches(string $from, string $to): bool
    {
        return $this->start->toDateString() === $from && $this->end->toDateString() === $to;
    }

    /** "1 – 30 Nov 2026", "24 Nov – 23 Dec 2026" or "24 Dec 2026 – 23 Jan 2027". */
    public function label(): string
    {
        $sameYear = $this->start->year === $this->end->year;
        $format = $sameYear ? ($this->start->month === $this->end->month ? 'j' : 'j M') : 'j M Y';

        return $this->start->format($format).' – '.$this->end->format('j M Y');
    }

    /** @return array<int, string> start day => label, for pickers */
    public static function dayOptions(): array
    {
        $options = [1 => '1st (calendar month)'];
        for ($day = 2; $day <= self::MAX_DAY; $day++) {
            $options[$day] = self::ordinal($day).' to '.self::ordinal($day - 1).' of next month';
        }

        return $options;
    }

    private static function ordinal(int $number): string
    {
        $suffix = in_array($number % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$number % 10] ?? 'th');

        return $number.$suffix;
    }
}
