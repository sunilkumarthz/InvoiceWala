<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A reporting week (Monday to Sunday) or calendar month that contains a given date.
 */
class TimePeriod
{
    public const TYPES = ['week' => 'Week', 'month' => 'Month'];

    private function __construct(
        public readonly string $type,
        public readonly Carbon $start,
        public readonly Carbon $end,
    ) {}

    public static function make(string $type, CarbonInterface|string|null $date = null): self
    {
        $type = array_key_exists($type, self::TYPES) ? $type : 'week';
        $day = Carbon::parse($date ?? Carbon::today())->startOfDay();

        return $type === 'month'
            ? new self('month', $day->copy()->startOfMonth(), $day->copy()->startOfMonth()->addMonth())
            : new self('week', $day->copy()->startOfWeek(CarbonInterface::MONDAY), $day->copy()->startOfWeek(CarbonInterface::MONDAY)->addWeek());
    }

    /** Reads ?period=week|month&date=YYYY-MM-DD, ignoring anything malformed. */
    public static function fromQuery(mixed $type, mixed $date): self
    {
        $parsed = null;
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                $parsed = Carbon::createFromFormat('!Y-m-d', $date);
            } catch (\Throwable) {
                $parsed = null;
            }
        }

        return self::make(is_string($type) ? $type : 'week', $parsed);
    }

    public function previous(): self
    {
        return self::make($this->type, $this->start->copy()->subDay());
    }

    public function next(): self
    {
        return self::make($this->type, $this->end);
    }

    public function contains(CarbonInterface $moment): bool
    {
        return $moment->gte($this->start) && $moment->lt($this->end);
    }

    /** Last day inside the period (the end itself is exclusive). */
    public function lastDay(): Carbon
    {
        return $this->end->copy()->subDay();
    }

    public function label(): string
    {
        if ($this->type === 'month') {
            return $this->start->format('F Y');
        }
        $last = $this->lastDay();
        $sameMonth = $this->start->month === $last->month;

        return $this->start->format($sameMonth ? 'j' : 'j M').' – '.$last->format('j M Y');
    }

    /** @return list<Carbon> every day in the period */
    public function days(): array
    {
        $days = [];
        for ($d = $this->start->copy(); $d->lt($this->end); $d->addDay()) {
            $days[] = $d->copy();
        }

        return $days;
    }
}
