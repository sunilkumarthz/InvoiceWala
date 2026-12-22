<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\Duration;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $today = Carbon::today();
        $fyStart = Carbon::create($today->month >= 4 ? $today->year : $today->year - 1, 4, 1);
        $fyLabel = $fyStart->year.'-'.substr((string) ($fyStart->year + 1), -2);

        $fy = Invoice::billable()->whereDate('invoice_date', '>=', $fyStart);

        $stats = [
            'fy_billed' => (clone $fy)->sum('total'),
            'fy_tax' => (clone $fy)->sum(DB::raw('cgst_total + sgst_total + igst_total + cess_total')),
            'fy_received' => (clone $fy)->where('status', 'paid')->sum('total'),
            'outstanding' => Invoice::billable()->whereIn('status', ['draft', 'sent'])->sum('total'),
            'outstanding_count' => Invoice::billable()->whereIn('status', ['draft', 'sent'])->count(),
            'overdue_count' => Invoice::billable()->whereIn('status', ['draft', 'sent'])
                ->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count(),
            'clients' => Client::count(),
            'invoices' => Invoice::count(),
        ];

        // One query for the whole year, grouped by month in PHP (works on MySQL and SQLite).
        $fyEnd = $fyStart->copy()->addYear()->subDay();
        $byMonth = Invoice::billable()
            ->whereBetween('invoice_date', [$fyStart->toDateString(), $fyEnd->toDateString()])
            ->get(['invoice_date', 'total'])
            ->groupBy(fn ($i) => $i->invoice_date->format('Y-m'))
            ->map->sum('total');

        $monthly = [];
        for ($m = 0; $m < 12; $m++) {
            $start = $fyStart->copy()->addMonths($m);
            $monthly[] = [
                'label' => $start->format('M'),
                'total' => (float) ($byMonth[$start->format('Y-m')] ?? 0),
                'current' => $start->isSameMonth($today),
            ];
        }

        $recent = Invoice::with('client', 'profile', 'proforma')->withoutConvertedProformas()->latest('invoice_date')->latest('id')->limit(8)->get();

        // -------------------------------------------------------------
        // Time Tracker on Dashboard (Weekly, Monthly, Custom & Project wise)
        // -------------------------------------------------------------
        $timeFilter = $request->query('time_filter');
        $fromDate = $request->query('from');
        $toDate = $request->query('to');
        $selectedProjectId = $request->integer('project_id');

        if ($fromDate && $toDate) {
            $timeFilter = 'custom';
            $tStart = Carbon::parse($fromDate)->startOfDay();
            $tEnd = Carbon::parse($toDate)->endOfDay();
        } elseif ($timeFilter === 'monthly') {
            $tStart = $today->copy()->startOfMonth();
            $tEnd = $today->copy()->endOfMonth();
        } else {
            // Default: weekly (Monday to Sunday)
            $timeFilter = 'weekly';
            $tStart = $today->copy()->startOfWeek(CarbonInterface::MONDAY);
            $tEnd = $today->copy()->endOfWeek(CarbonInterface::SUNDAY)->endOfDay();
        }

        $allProjects = Project::with('client:id,name')->orderBy('name')->get();

        $timeQuery = TimeEntry::query()
            ->with(['project.client:id,name', 'invoice:id,number', 'user:id,name'])
            ->where('started_at', '>=', $tStart)
            ->where('started_at', '<=', $tEnd);

        if ($selectedProjectId) {
            $timeQuery->where('project_id', $selectedProjectId);
        }

        $timeEntries = $timeQuery->orderByDesc('started_at')->get();

        $now = now();
        $totalSeconds = $timeEntries->sum(fn ($e) => $e->elapsedSeconds($now));
        $billableEntries = $timeEntries->where('billable', true);
        $billableSeconds = $billableEntries->sum(fn ($e) => $e->elapsedSeconds($now));

        $calcProjectAmount = function ($project, $secs) {
            if (! $project) {
                return 0;
            }
            $hours = $secs / 3600;
            if ($project->isHourly()) {
                return round($hours * ($project->hourly_rate ?? 0), 2);
            }
            if ($project->isMonthlyHours()) {
                $included = (float) ($project->monthly_hours ?? 0);
                $fee = (float) ($project->monthly_fee ?? 0);
                $rate = (float) ($project->hourly_rate ?? 0);
                if ($hours > $included && $included > 0) {
                    return round($fee + (($hours - $included) * $rate), 2);
                }

                return round($fee, 2);
            }
            if ($project->isFixedCost()) {
                return round((float) ($project->fixed_cost ?? 0), 2);
            }

            return round($hours * ($project->hourly_rate ?? 0), 2);
        };

        $runningEntry = TimeEntry::with('project.client:id,name')->whereNull('ended_at')->first();

        // Project-wise breakdown for the selected period
        $timeByProject = $timeEntries->groupBy('project_id')->map(function ($group) use ($now, $totalSeconds, $calcProjectAmount) {
            $project = $group->first()->project;
            $seconds = $group->sum(fn ($e) => $e->elapsedSeconds($now));
            $billable = $group->where('billable', true);
            $billableSecs = $billable->sum(fn ($e) => $e->elapsedSeconds($now));
            $amount = $calcProjectAmount($project, $billableSecs);
            $unbilledSecs = $billable->whereNull('invoice_id')->whereNotNull('ended_at')->sum('duration_seconds');
            $percent = $totalSeconds > 0 ? round(($seconds / $totalSeconds) * 100, 1) : 0;

            return [
                'project' => $project,
                'seconds' => $seconds,
                'billable_seconds' => $billableSecs,
                'amount' => $amount,
                'unbilled_seconds' => $unbilledSecs,
                'entry_count' => $group->count(),
                'percent' => $percent,
            ];
        })->sortByDesc('seconds')->values();

        $billableAmount = $timeByProject->sum('amount');
        $unbilledAmount = $timeByProject->sum(fn ($p) => $calcProjectAmount($p['project'], $p['unbilled_seconds']));
        $unbilledEntries = $billableEntries->whereNull('invoice_id')->whereNotNull('ended_at');
        $unbilledSeconds = $unbilledEntries->sum('duration_seconds');

        $timeSummary = [
            'total_seconds' => $totalSeconds,
            'total_clock' => Duration::clock($totalSeconds),
            'total_hours' => Duration::hours($totalSeconds),
            'billable_seconds' => $billableSeconds,
            'billable_clock' => Duration::clock($billableSeconds),
            'billable_hours' => Duration::hours($billableSeconds),
            'billable_amount' => $billableAmount,
            'unbilled_seconds' => $unbilledSeconds,
            'unbilled_clock' => Duration::clock($unbilledSeconds),
            'unbilled_hours' => Duration::hours($unbilledSeconds),
            'unbilled_amount' => $unbilledAmount,
            'count' => $timeEntries->count(),
            'running' => $runningEntry,
        ];

        return view('dashboard', [
            'stats' => $stats,
            'recent' => $recent,
            'monthly' => $monthly,
            'fyLabel' => $fyLabel,
            'fyStart' => $fyStart->toDateString(),
            'timeFilter' => $timeFilter,
            'timeStart' => $tStart->toDateString(),
            'timeEnd' => $tEnd->toDateString(),
            'selectedProjectId' => $selectedProjectId,
            'allProjects' => $allProjects,
            'allClients' => Client::orderBy('name')->get(['id', 'name']),
            'timeEntries' => $timeEntries,
            'timeSummary' => $timeSummary,
            'timeByProject' => $timeByProject,
        ]);
    }
}
