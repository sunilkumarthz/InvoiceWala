<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\Duration;
use App\Support\TimePeriod;
use App\Support\WeeklyTimeReport;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The Time page: weekly and monthly reports of tracked time, plus manual entries.
 * Most time arrives from the InvoiceWala Timer desktop app through the API.
 */
class TimeEntryController extends Controller
{
    public const BILLING_FILTERS = [
        'unbilled' => 'Unbilled',
        'billed' => 'Billed',
        'non_billable' => 'Non-billable',
    ];

    public function index(Request $request)
    {
        $period = $this->period($request);
        $entries = $this->filteredQuery($request, $period->start, $period->end)
            ->with('project.client:id,name', 'invoice:id,number', 'user:id,name')
            ->orderBy('started_at')->get();

        return view('time.index', [
            'period' => $period,
            'entries' => $entries,
            'billingUrl' => $this->billingUrl($request, $entries, $period->start, $period->lastDay()),
            'summary' => $this->summary($entries),
            'byProject' => $this->byProject($entries),
            'byDay' => $this->byDay($entries, $period),
            'projects' => Project::with('client:id,name')->orderBy('name')->get(['id', 'name', 'client_id', 'status']),
            'clients' => Client::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request)
    {
        $period = $this->period($request);
        $entries = $this->filteredQuery($request, $period->start, $period->end)
            ->with('project.client:id,name', 'invoice:id,number', 'user:id,name')
            ->orderBy('started_at')->get();
        $name = 'time-'.$period->type.'-'.$period->start->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($entries) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and symbols correctly
            $put = fn (array $row) => fputcsv($out, array_map([InvoiceController::class, 'csvCell'], $row));
            $put(['Date', 'Start', 'End', 'Hours', 'Duration', 'Client', 'Project', 'Task', 'Notes', 'Billable',
                'Rate', 'Amount', 'Invoice', 'Source', 'Tracked by']);
            foreach ($entries as $e) {
                $seconds = $e->elapsedSeconds();
                // Same rate as the Time page summary; the amount uses the unrounded rate so the two agree.
                $rate = $e->billable ? $e->project->effectiveHourlyRate() : 0;
                $put([
                    $e->started_at->format('d/m/Y'), $e->started_at->format('H:i'), $e->ended_at?->format('H:i') ?? 'running',
                    Duration::hours($seconds), Duration::clock($seconds), $e->project->client?->name, $e->project->name,
                    $e->task, $e->notes, $e->billable ? 'Yes' : 'No', round($rate, 2), round($seconds / 3600 * $rate, 2),
                    $e->invoice?->number, TimeEntry::SOURCES[$e->source] ?? $e->source, $e->user?->name,
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Weekly report: weeks counted from the chosen start date, with the hours and tasks of each week. */
    public function weekly(Request $request)
    {
        $report = $this->weeklyReport($request);
        $entries = $this->weeklyEntries($request, $report);
        $weeks = $report->weeks($entries);

        return view('time.weekly', [
            'report' => $report,
            'weeks' => $weeks,
            'billingUrl' => $this->billingUrl($request, $entries, $report->from, $report->to),
            'total' => array_sum(array_column($weeks, 'seconds')),
            'billable' => array_sum(array_column($weeks, 'billable_seconds')),
            'count' => $entries->count(),
            'showProject' => $entries->pluck('project_id')->unique()->count() > 1,
            'projects' => Project::with('client:id,name')->orderBy('name')->get(['id', 'name', 'client_id', 'status']),
        ]);
    }

    /** The weekly report as CSV: one row per week with its hours and tasks, then a total row. */
    public function weeklyExport(Request $request)
    {
        $report = $this->weeklyReport($request);
        $entries = $this->weeklyEntries($request, $report);
        $weeks = $report->weeks($entries);
        $showProject = $entries->pluck('project_id')->unique()->count() > 1;
        $name = 'time-weekly-'.$report->from->format('Y-m-d').'-to-'.$report->to->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($report, $weeks, $showProject) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and symbols correctly
            $put = fn (array $row) => fputcsv($out, array_map([InvoiceController::class, 'csvCell'], $row));
            $put(['Week', 'From', 'To', 'Days', 'Hours', 'Duration', 'Billable hours', 'Entries', 'Tasks']);
            foreach ($weeks as $week) {
                $tasks = array_map(fn (array $task) => ($showProject && $task['project'] ? $task['project']->name.': ' : '')
                    .$task['task'].' ('.Duration::clock($task['seconds']).' h)', $week['tasks']);
                $put([
                    $week['number'], $week['start']->format('d/m/Y'), $week['last']->format('d/m/Y'), $week['days'],
                    Duration::hours($week['seconds']), Duration::clock($week['seconds']), Duration::hours($week['billable_seconds']),
                    $week['entries'], implode("\n", $tasks),
                ]);
            }
            $total = array_sum(array_column($weeks, 'seconds'));
            $put([
                'Total', $report->from->format('d/m/Y'), $report->to->format('d/m/Y'), array_sum(array_column($weeks, 'days')),
                Duration::hours($total), Duration::clock($total), Duration::hours(array_sum(array_column($weeks, 'billable_seconds'))),
                array_sum(array_column($weeks, 'entries')), '',
            ]);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request)
    {
        $entry = new TimeEntry([
            'project_id' => $request->integer('project') ?: null,
            'billable' => true,
            'started_at' => now()->subHour()->startOfMinute(),
            'ended_at' => now()->startOfMinute(),
        ]);

        return $this->form($entry);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $entry = new TimeEntry(array_merge($data, ['source' => 'web']));
        $entry->user()->associate($request->user());
        $entry->save();

        return redirect()->route('time.index', ['date' => $entry->started_at->toDateString()])
            ->with('success', Duration::clock($entry->duration_seconds).' h added to '.$entry->project->name.'.');
    }

    public function edit(TimeEntry $time)
    {
        if ($time->isLocked()) {
            return redirect()->route('time.index', ['date' => $time->started_at->toDateString()])
                ->with('error', 'This time is on invoice '.$time->invoice?->number.' and cannot be changed.');
        }
        // A running timer is stopped by saving the form; offer "now" as the end time.
        if ($time->isRunning()) {
            $time->ended_at = now()->startOfMinute();
        }

        return $this->form($time);
    }

    public function update(Request $request, TimeEntry $time)
    {
        if ($time->isLocked()) {
            return back()->with('error', 'This time is on invoice '.$time->invoice?->number.' and cannot be changed.');
        }
        $time->update($this->validated($request));

        return redirect()->route('time.index', ['date' => $time->started_at->toDateString()])->with('success', 'Time entry updated.');
    }

    public function destroy(TimeEntry $time)
    {
        if ($time->isLocked()) {
            return back()->with('error', 'This time is on invoice '.$time->invoice?->number.' and cannot be deleted.');
        }
        $time->delete();

        return back()->with('success', 'Time entry deleted.');
    }

    // ---------------------------------------------------------------------

    private function period(Request $request): TimePeriod
    {
        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));

        return TimePeriod::fromQuery($request->query('period'), $request->query('date'));
    }

    private function weeklyReport(Request $request): WeeklyTimeReport
    {
        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));

        return WeeklyTimeReport::fromQuery($request->query('from'), $request->query('to'));
    }

    /** @return Collection<int, TimeEntry> */
    private function weeklyEntries(Request $request, WeeklyTimeReport $report): Collection
    {
        return $this->filteredQuery($request, $report->from, $report->end())
            ->with('project.client:id,name')->orderBy('started_at')->get();
    }

    /** Open the hourly project's logs for the exact dates shown on the report. */
    private function billingUrl(Request $request, Collection $entries, CarbonInterface $from, CarbonInterface $to): ?string
    {
        $project = $entries->first()?->project;
        if (! $request->integer('project_id') || ! $project?->isHourly()) {
            return null;
        }

        return route('projects.invoice', ['project' => $project, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
    }

    /** Entries that started inside [$from, $to), narrowed by the project, client and billing filters. */
    private function filteredQuery(Request $request, CarbonInterface $from, CarbonInterface $to)
    {
        $billing = array_key_exists((string) $request->query('billing'), self::BILLING_FILTERS) ? $request->query('billing') : null;

        return TimeEntry::query()
            ->startedBetween($from, $to)
            ->when($request->integer('project_id'), fn ($q, $v) => $q->where('project_id', $v))
            ->when($request->integer('client_id'), fn ($q, $v) => $q->whereHas('project', fn ($p) => $p->where('client_id', $v)))
            ->when($billing, function ($q, $v) {
                match ($v) {
                    'unbilled' => $q->where('billable', true)->whereNull('invoice_id'),
                    'billed' => $q->whereNotNull('invoice_id'),
                    'non_billable' => $q->where('billable', false),
                };
            });
    }

    /** @param Collection<int, TimeEntry> $entries */
    private function summary(Collection $entries): array
    {
        $now = now();
        $billable = $entries->where('billable', true);
        $calcEntryAmount = fn (TimeEntry $e) => $e->elapsedSeconds($now) / 3600 * ($e->project?->effectiveHourlyRate() ?? 0);

        return [
            'total' => $entries->sum(fn (TimeEntry $e) => $e->elapsedSeconds($now)),
            'billable' => $billable->sum(fn (TimeEntry $e) => $e->elapsedSeconds($now)),
            'amount' => round($billable->sum($calcEntryAmount), 2),
            'unbilled_amount' => round($billable->whereNull('invoice_id')->sum($calcEntryAmount), 2),
            'count' => $entries->count(),
            'running' => $entries->first(fn (TimeEntry $e) => $e->isRunning()),
        ];
    }

    /** @param Collection<int, TimeEntry> $entries */
    private function byProject(Collection $entries): Collection
    {
        $now = now();

        return $entries->groupBy('project_id')->map(function (Collection $group) use ($now) {
            $project = $group->first()->project;
            $billable = $group->where('billable', true);
            $billableSeconds = $billable->sum(fn (TimeEntry $e) => $e->elapsedSeconds($now));
            $unbilledSeconds = $billable->whereNull('invoice_id')->whereNotNull('ended_at')->sum('duration_seconds');

            $amount = match ($project?->billing_type ?? 'hourly') {
                'monthly_hours' => round((float) ($project->monthly_fee ?? 0), 2),
                'fixed_cost' => round((float) ($project->fixed_cost ?? 0), 2),
                default => round($billableSeconds / 3600 * ($project?->hourly_rate ?? 0), 2),
            };

            return [
                'project' => $project,
                'seconds' => $group->sum(fn (TimeEntry $e) => $e->elapsedSeconds($now)),
                'billable_seconds' => $billableSeconds,
                'amount' => $amount,
                'unbilled_seconds' => $unbilledSeconds,
            ];
        })->sortByDesc('seconds')->values();
    }

    /** @param Collection<int, TimeEntry> $entries */
    private function byDay(Collection $entries, TimePeriod $period): array
    {
        $now = now();
        $perDay = $entries->groupBy(fn (TimeEntry $e) => $e->started_at->toDateString())
            ->map(fn (Collection $group) => $group->sum(fn (TimeEntry $e) => $e->elapsedSeconds($now)));

        return array_map(fn (Carbon $day) => [
            'date' => $day,
            'seconds' => (int) ($perDay[$day->toDateString()] ?? 0),
            'today' => $day->isToday(),
        ], $period->days());
    }

    private function form(TimeEntry $entry)
    {
        $projects = Project::with('client:id,name')
            ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $entry->project_id))
            ->orderBy('name')->get();
        if ($projects->isEmpty()) {
            return redirect()->route('projects.create')->with('error', 'Create a project first. Time is always tracked against a project.');
        }

        return view('time.form', ['entry' => $entry, 'projects' => $projects]);
    }

    /** The form sends a date with start and end times. An end before the start means the work ran past midnight. */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'task' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'different:start'],
            'billable' => ['boolean'],
        ], [
            'task.required' => 'Describe the task you worked on.',
            'end.different' => 'The end time must differ from the start time.',
            'date.before_or_equal' => 'Time cannot be added for a future date.',
        ]);

        $start = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['start']);
        $end = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['end']);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [
            'project_id' => $data['project_id'],
            'task' => trim($data['task']),
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            'started_at' => $start->startOfMinute(),
            'ended_at' => $end->startOfMinute(),
            'billable' => $request->boolean('billable'),
        ];
    }
}
