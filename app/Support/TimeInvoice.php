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
    public const GROUPING = [
        'task' => 'One line per task',
        'day' => 'One line per day',
        'entry' => 'One line per time entry',
        'project' => 'One line for the whole period',
    ];

    /**
     * Each entry is rounded up to the project's billing increment before it is added to a line.
     *
     * @param  Collection<int, TimeEntry>  $entries
     * @return list<array{key: string, description: string, hsn_sac: ?string, qty: float, unit: string, rate: float, gst_rate: float, cess_rate: float, seconds: int, entries: int}>
     */
    public static function lines(Project $project, Collection $entries, string $grouping, float $rate, ?string $hsnSac = null, float $gstRate = 0): array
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
        foreach ($groups as $groupKey => $group) {
            $seconds = $group->sum(fn (TimeEntry $e) => Duration::roundUp($e->duration_seconds, $project->rounding_minutes));
            $lines[] = [
                'key' => md5($grouping.'|'.$groupKey),
                'description' => Str::limit(self::describe($project, $group, $grouping), 1990),
                'hsn_sac' => $hsnSac ?: null,
                'qty' => Duration::hours($seconds),
                'unit' => 'hrs',
                'rate' => round($rate, 2),
                'gst_rate' => $gstRate,
                'cess_rate' => 0,
                'seconds' => $seconds,
                'entries' => $group->count(),
            ];
        }

        return $lines;
    }

    /**
     * Replaces the tracked hours of a line with the hours typed on the Bill time page.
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
