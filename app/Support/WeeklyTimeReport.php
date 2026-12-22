<?php

namespace App\Support;

use App\Models\Project;
use App\Models\TimeEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A date range split into weeks counted from its first day, not Monday weeks.
 *
 * A range that starts on Wednesday 2 Dec has weeks 2–8 Dec, 9–15 Dec and so on. The last week stops at
 * the end date, so it can be shorter than seven days.
 */
class WeeklyTimeReport
{
    /** Longest report: about a year. A longer range is cut short at the end. */
    public const MAX_WEEKS = 53;

    private function __construct(
        public readonly Carbon $from,
        public readonly Carbon $to,
        public readonly bool $shortened,
    ) {}

    /**
     * Reads ?from=YYYY-MM-DD&to=YYYY-MM-DD. A missing or malformed date falls back to the current month,
     * an end before the start becomes the start, and a range over MAX_WEEKS ends after MAX_WEEKS weeks.
     */
    public static function fromQuery(mixed $from, mixed $to): self
    {
        $month = TimePeriod::make('month');
        $start = self::date($from) ?? $month->start;
        $end = self::date($to) ?? $month->lastDay();
        if ($end->lt($start)) {
            $end = $start->copy();
        }
        $limit = $start->copy()->addWeeks(self::MAX_WEEKS)->subDay();

        return $end->gt($limit) ? new self($start, $limit, true) : new self($start, $end, false);
    }

    /** First moment after the range, for queries on [from, end). */
    public function end(): Carbon
    {
        return $this->to->copy()->addDay();
    }

    public function label(): string
    {
        return self::rangeLabel($this->from, $this->to);
    }

    /** "2 – 8 Dec 2026", "30 Nov – 6 Dec 2026" or "30 Dec 2026 – 5 Jan 2027". */
    public static function rangeLabel(CarbonInterface $first, CarbonInterface $last): string
    {
        if ($first->isSameDay($last)) {
            return $first->format('j M Y');
        }
        $sameYear = $first->year === $last->year;
        $format = $sameYear ? ($first->month === $last->month ? 'j' : 'j M') : 'j M Y';

        return $first->format($format).' – '.$last->format('j M Y');
    }

    /**
     * Each week of the range with the time of the entries that started in it, and that time per task.
     * The same task on the same project is one line, however it was capitalised or spaced. Busiest task first.
     *
     * @param  Collection<int, TimeEntry>  $entries  entries that started inside the range, with their project loaded
     * @return list<array{number: int, start: Carbon, last: Carbon, days: int, seconds: int, billable_seconds: int, entries: int, tasks: list<array{project: ?Project, task: string, seconds: int}>}>
     */
    public function weeks(Collection $entries, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $weekOfDay = [];
        $weeks = [];
        for ($start = $this->from->copy(); $start->lte($this->to); $start->addWeek()) {
            $last = $start->copy()->addDays(6)->min($this->to)->copy();
            $days = 0;
            for ($day = $start->copy(); $day->lte($last); $day->addDay()) {
                $weekOfDay[$day->toDateString()] = count($weeks);
                $days++;
            }
            $weeks[] = ['start' => $start->copy(), 'last' => $last, 'days' => $days, 'entries' => []];
        }

        foreach ($entries as $entry) {
            $index = $weekOfDay[$entry->started_at->toDateString()] ?? null;
            if ($index !== null) {
                $weeks[$index]['entries'][] = $entry;
            }
        }

        return array_map(function (array $week, int $index) use ($now) {
            $entries = collect($week['entries']);
            $seconds = fn (TimeEntry $e) => $e->elapsedSeconds($now);
            $tasks = $entries
                ->groupBy(fn (TimeEntry $e) => $e->project_id.'|'.mb_strtolower(preg_replace('/\s+/u', ' ', trim($e->task))))
                ->map(fn (Collection $group) => [
                    'project' => $group->first()->project,
                    'task' => trim($group->first()->task),
                    'seconds' => (int) $group->sum($seconds),
                ])
                ->sortByDesc('seconds')->values()->all();

            return [
                'number' => $index + 1,
                'start' => $week['start'],
                'last' => $week['last'],
                'days' => $week['days'],
                'seconds' => (int) $entries->sum($seconds),
                'billable_seconds' => (int) $entries->where('billable', true)->sum($seconds),
                'entries' => $entries->count(),
                'tasks' => $tasks,
            ];
        }, $weeks, array_keys($weeks));
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
