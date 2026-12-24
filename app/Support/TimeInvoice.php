<?php

namespace App\Support;

use App\Models\Project;
use App\Models\TimeEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns tracked time into invoice lines: hours × hourly rate.
 */
class TimeInvoice
{
    private const SECONDS_PER_HUNDREDTH = 36;

    public const GROUPING = [
        'task' => 'One line per task',
        'day' => 'One line per day',
        'entry' => 'One line per time entry',
        'project' => 'One line for the whole period',
    ];

    /**
     * Sum tracked seconds before converting to decimal invoice quantities.
     * Only manual edits change the hours billed.
     *
     * @param  Collection<int, TimeEntry>  $entries
     * @param  array<string, string>  $durations  Line key to hours and minutes
     * @return list<array{key: string, description: string, hsn_sac: ?string, qty: float, unit: string, rate: float, gst_rate: float, cess_rate: float, seconds: int, bill_seconds: int, entries: int}>
     */
    public static function lines(Project $project, Collection $entries, string $grouping, float $rate, ?string $hsnSac = null, float $gstRate = 0, array $durations = []): array
    {
        $grouping = array_key_exists($grouping, self::GROUPING) ? $grouping : 'task';
        $sorted = $entries->sortBy(fn (TimeEntry $e) => $e->started_at->getTimestamp())->values();

        $groups = $sorted->groupBy(fn (TimeEntry $e) => match ($grouping) {
            'day' => $e->started_at->toDateString(),
            'entry' => (string) $e->uuid,
            'project' => 'all',
            default => mb_strtolower(trim($e->task)),
        });

        $lines = [];
        $remainders = [];
        foreach ($groups as $groupKey => $group) {
            $key = md5($grouping.'|'.$groupKey);
            $seconds = (int) $group->sum('duration_seconds');
            $edited = isset($durations[$key]) ? Duration::parseClock($durations[$key]) : null;
            // Unchanged H:MM fields must retain sub-minute time across all the logs.
            $billSeconds = $edited === null || intdiv($edited, 60) === intdiv($seconds, 60) ? $seconds : $edited;
            $remainders[] = $billSeconds % self::SECONDS_PER_HUNDREDTH;
            $lines[] = [
                'key' => $key,
                'description' => Str::limit(self::describe($project, $group, $grouping), 1990),
                'hsn_sac' => $hsnSac ?: null,
                'qty' => intdiv($billSeconds, self::SECONDS_PER_HUNDREDTH) / 100.0,
                'unit' => 'hrs',
                'rate' => round($rate, 2),
                'gst_rate' => $gstRate,
                'cess_rate' => 0,
                'seconds' => $seconds,
                'bill_seconds' => $billSeconds,
                'entries' => $group->count(),
            ];
        }

        // Invoice quantities have two decimals. Give the remaining hundredths to the
        // largest fractions so regrouping logs never changes the total hours.
        $extra = (int) round(array_sum($remainders) / self::SECONDS_PER_HUNDREDTH);
        if ($extra > 0) {
            arsort($remainders, SORT_NUMERIC);
            foreach (array_slice(array_keys($remainders), 0, $extra) as $index) {
                $lines[$index]['qty'] = round($lines[$index]['qty'] + 0.01, 2);
            }
        }

        return $lines;
    }

    /**
     * Older Bill Time forms submitted decimal hours rather than clock durations.
     * Lines are matched by key, so a typed value never lands on another line.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $hours  line key => hours
     * @return list<array<string, mixed>>
     */
    public static function withHours(array $lines, array $hours): array
    {
        return array_map(function (array $line) use ($hours) {
            $typed = $hours[$line['key']] ?? null;
            if (is_numeric($typed)) {
                $line['qty'] = round(max(0, (float) $typed), 2);
            }

            return $line;
        }, $lines);
    }

    /**
     * Identifies the exact time entries shown on the Bill time page. When any of them changes,
     * is added or is removed before the invoice is created, the fingerprint changes too.
     *
     * @param  Collection<int, TimeEntry>  $entries
     */
    public static function fingerprint(Collection $entries): string
    {
        return hash('sha256', $entries->sortBy('id')
            ->map(fn (TimeEntry $e) => $e->id.':'.$e->duration_seconds.':'.$e->updated_at?->getTimestamp())
            ->implode('|'));
    }

    /** @param Collection<int, TimeEntry> $group */
    private static function describe(Project $project, Collection $group, string $grouping): string
    {
        $first = $group->first()->started_at;
        $last = $group->last()->started_at;
        $range = $first->isSameDay($last)
            ? $first->format('d M Y')
            : $first->format($first->year === $last->year ? 'd M' : 'd M Y').' – '.$last->format('d M Y');
        $tasks = $group->pluck('task')->map(fn ($t) => trim($t))->unique(fn ($t) => mb_strtolower($t))->values();

        return match ($grouping) {
            'day' => $project->name.' – '.$first->format('d M Y').': '.$tasks->implode('; '),
            'entry' => trim($group->first()->task).' – '.$first->format('d M Y'),
            'project' => $project->name.' – work from '.$range,
            default => $tasks->first().' ('.$range.')',
        };
    }
}
