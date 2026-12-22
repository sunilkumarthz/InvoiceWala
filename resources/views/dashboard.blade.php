@extends('layouts.app')
@section('title', 'Dashboard')
@php use App\Support\Money; @endphp

@section('crumbs')
    {{ now()->format('l, d F Y') }}
@endsection

@section('actions')
    <div class="d-flex gap-2">
        <a href="{{ route('time.create') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-clock-history"></i><span class="d-none d-sm-inline"> Log time</span></a>
        <a href="{{ route('invoices.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline"> New invoice</span></a>
    </div>
@endsection

@section('content')
@php
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
    $max = max(1, max(array_column($monthly, 'total')));
    $cards = [
        ['Billed in FY '.$fyLabel, $stats['fy_billed'], 'bi-graph-up-arrow', 'Invoices and tax invoices', route('invoices.index', ['from' => $fyStart])],
        ['Received in FY '.$fyLabel, $stats['fy_received'], 'bi-cash-coin', 'Marked as paid', route('invoices.index', ['status' => 'paid', 'from' => $fyStart])],
        ['Outstanding', $stats['outstanding'], 'bi-hourglass-split', $stats['outstanding_count'].' unpaid '.\Illuminate\Support\Str::plural('invoice', $stats['outstanding_count']), route('invoices.index', ['status' => 'unpaid'])],
        ['GST in FY '.$fyLabel, $stats['fy_tax'], 'bi-percent', 'CGST + SGST + IGST + cess', route('invoices.index', ['from' => $fyStart])],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h2 class="h5 fw-semibold mb-0">Hello, {{ $firstName }}</h2>
        <div class="text-muted small">Here is how financial year {{ $fyLabel }} looks so far.</div>
    </div>
</div>

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon, $hint, $href])
        <div class="col-sm-6 col-xl-3">
            <a href="{{ $href }}" class="card stat h-100">
                <div class="card-body">
                    <span class="chip"><i class="bi {{ $icon }}"></i></span>
                    <div class="min-w-0">
                        <div class="label">{{ $label }}</div>
                        <div class="value">₹{{ Money::short($value) }}</div>
                        <div class="hint">{{ $hint }}</div>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

@if ($stats['overdue_count'] > 0)
    <div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div class="flex-grow-1">{{ $stats['overdue_count'] }} {{ \Illuminate\Support\Str::plural('invoice', $stats['overdue_count']) }} {{ $stats['overdue_count'] === 1 ? 'is' : 'are' }} past the due date.</div>
        <a href="{{ route('invoices.index', ['status' => 'overdue']) }}" class="btn btn-sm btn-warning">Review overdue</a>
    </div>
@endif

{{-- ========================================================================= --}}
{{-- PROJECT TIME TRACKER SECTION ON DASHBOARD (WPSimplified Elevated UI)       --}}
{{-- ========================================================================= --}}
<div class="tt-container mb-4">
    <div class="tt-header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <span class="chip chip-lg">
                    <i class="bi bi-stopwatch-fill"></i>
                </span>
                <div>
                    <h3 class="h5 fw-bold mb-0">Project Time Tracker</h3>
                    <div class="small text-muted">
                        @if ($timeFilter === 'weekly')
                            <span class="badge bg-light text-dark border me-1">Week</span> {{ \Carbon\Carbon::parse($timeStart)->format('d M') }} – {{ \Carbon\Carbon::parse($timeEnd)->format('d M Y') }}
                        @elseif ($timeFilter === 'monthly')
                            <span class="badge bg-light text-dark border me-1">Month</span> {{ \Carbon\Carbon::parse($timeStart)->format('F Y') }}
                        @else
                            <span class="badge bg-light text-dark border me-1">Custom</span> {{ \Carbon\Carbon::parse($timeStart)->format('d M Y') }} – {{ \Carbon\Carbon::parse($timeEnd)->format('d M Y') }}
                        @endif
                    </div>
                </div>
            </div>

            @if ($timeSummary['running'])
                <div class="tt-badge-pulse" data-running-timer data-started="{{ $timeSummary['running']->started_at->timestamp }}">
                    <span class="dot"></span>
                    <span><strong>RECORDING:</strong> {{ $timeSummary['running']->project->name }} · {{ $timeSummary['running']->task }}</span>
                    <span class="badge bg-white text-success border border-success-subtle ms-1 font-monospace" data-live-clock>{{ \App\Support\Duration::clock($timeSummary['running']->elapsedSeconds()) }}</span>
                </div>
            @endif

            <div class="d-flex flex-wrap gap-2 tt-actions">
                <button type="button" class="btn btn-sm btn-gradient-brand shadow-sm" data-bs-toggle="modal" data-bs-target="#quickProjectModal"><i class="bi bi-plus-lg me-1"></i> New Project</button>
                <a href="{{ route('time.index') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-up-right-square me-1"></i> Full Time Sheet</a>
                <a href="{{ route('projects.index') }}" class="btn btn-sm btn-light border"><i class="bi bi-folder me-1"></i> Projects</a>
            </div>
        </div>

        {{-- Sleek Filters Toolbar --}}
        <form method="GET" action="{{ route('dashboard') }}" class="row g-2 align-items-center mt-3 pt-3 border-top">
            <input type="hidden" name="time_filter" id="time_filter_input" value="{{ $timeFilter }}">

            {{-- Segmented Pill Buttons --}}
            <div class="col-auto">
                <div class="tt-seg-filter">
                    <a href="{{ route('dashboard', array_merge(request()->except(['time_filter', 'from', 'to']), ['time_filter' => 'weekly'])) }}"
                       class="tt-seg-item {{ $timeFilter === 'weekly' ? 'active' : '' }}">
                       <i class="bi bi-calendar-week me-1"></i> Weekly
                    </a>
                    <a href="{{ route('dashboard', array_merge(request()->except(['time_filter', 'from', 'to']), ['time_filter' => 'monthly'])) }}"
                       class="tt-seg-item {{ $timeFilter === 'monthly' ? 'active' : '' }}">
                       <i class="bi bi-calendar-month me-1"></i> Monthly
                    </a>
                </div>
            </div>

            {{-- Custom Date Range --}}
            <div class="col-12 col-sm-auto d-flex align-items-center gap-1">
                <span class="small text-muted fw-medium px-1 hide-xs">Dates:</span>
                <input type="date" name="from" value="{{ request('from', $timeStart) }}" class="form-control form-control-sm tt-filter-date" aria-label="From date">
                <span class="text-muted">–</span>
                <input type="date" name="to" value="{{ request('to', $timeEnd) }}" class="form-control form-control-sm tt-filter-date" aria-label="To date">
            </div>

            {{-- Project Wise Filter --}}
            <div class="col-sm-auto">
                <select name="project_id" class="form-select form-select-sm tt-filter-project" aria-label="Project">
                    <option value="">All Projects</option>
                    @foreach ($allProjects as $p)
                        <option value="{{ $p->id }}" {{ (int) $selectedProjectId === $p->id ? 'selected' : '' }}>
                            {{ $p->client?->name ? $p->client->name.' · ' : '' }}{{ $p->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-funnel-fill me-1"></i> Apply Filter</button>
                @if (request()->hasAny(['time_filter', 'from', 'to', 'project_id']))
                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-light border px-2" title="Reset Filters"><i class="bi bi-x-circle me-1"></i> Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="p-4">
        @if ($allProjects->isEmpty())
            <div class="tt-callout mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <span class="chip chip-lg"><i class="bi bi-folder-plus"></i></span>
                    <div>
                        <h4 class="h5 fw-bold mb-1">Create your first project</h4>
                        <div class="small text-muted">Projects can be <strong>Hourly Billing</strong>, <strong>Monthly Fixed Hours</strong>, or <strong>Fixed Cost</strong>. Time tracking works across all models!</div>
                    </div>
                </div>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#quickProjectModal"><i class="bi bi-plus-lg me-1"></i> Create Project Now</button>
            </div>
        @endif

        {{-- Time Tracker Metric Cards (Elevated) --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="tt-stat-card">
                    <div class="chip-box"><i class="bi bi-clock-history"></i></div>
                    <div class="text-muted small fw-medium">Total Tracked</div>
                    <div class="h3 fw-bold mb-0 tt-stat-value">{{ $timeSummary['total_clock'] }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
                    <div class="small text-muted mt-1">{{ $timeSummary['count'] }} {{ \Illuminate\Support\Str::plural('task', $timeSummary['count']) }} logged</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="tt-stat-card">
                    <div class="chip-box"><i class="bi bi-currency-rupee"></i></div>
                    <div class="text-muted small fw-medium">Billable Value</div>
                    <div class="h3 fw-bold text-success mb-0 tt-stat-value">₹{{ Money::inr($timeSummary['billable_amount']) }}</div>
                    <div class="small text-muted mt-1">{{ $timeSummary['billable_clock'] }} hrs billable</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="tt-stat-card">
                    <div class="chip-box"><i class="bi bi-receipt"></i></div>
                    <div class="text-muted small fw-medium">Unbilled (Ready)</div>
                    <div class="h3 fw-bold text-primary mb-0 tt-stat-value">₹{{ Money::inr($timeSummary['unbilled_amount']) }}</div>
                    <div class="small text-muted mt-1">{{ $timeSummary['unbilled_clock'] }} hrs to invoice</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="tt-stat-card">
                    <div class="chip-box"><i class="bi bi-folder2-open"></i></div>
                    <div class="text-muted small fw-medium">Active Projects</div>
                    <div class="h3 fw-bold mb-0 tt-stat-value">{{ $timeByProject->count() }}</div>
                    <div class="small text-muted mt-1">with recorded time</div>
                </div>
            </div>
        </div>

        {{-- Project Wise Breakdown (Bento Cards) --}}
        @if ($timeByProject->isNotEmpty())
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="h6 fw-bold text-uppercase text-muted mb-0 tt-section-title">Project Progress & Utilization</h4>
                <span class="small text-muted">{{ $timeByProject->count() }} active {{ \Illuminate\Support\Str::plural('project', $timeByProject->count()) }}</span>
            </div>
            <div class="row g-3 mb-4">
                @foreach ($timeByProject as $item)
                    @php
                        $proj = $item['project'];
                    @endphp
                    <div class="col-md-6 col-xl-4">
                        <div class="tt-proj-card">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div class="min-w-0">
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        <a href="{{ route('projects.show', $proj) }}" class="fw-bold text-dark text-truncate text-decoration-none tt-proj-name">
                                            {{ $proj->name }}
                                        </a>
                                        @if ($proj->isHourly())
                                            <span class="badge tt-type">Hourly</span>
                                        @elseif ($proj->isMonthlyHours())
                                            <span class="badge tt-type">Monthly ({{ $proj->monthly_hours }}h)</span>
                                        @elseif ($proj->isFixedCost())
                                            <span class="badge tt-type">Fixed Cost</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted text-truncate">{{ $proj->client?->name ?? 'No client linked' }}</div>
                                </div>
                                <span class="badge badge-soft tabular px-2 py-1">
                                    {{ \App\Support\Duration::clock($item['seconds']) }} h
                                </span>
                            </div>

                            {{-- Custom Gradient Progress Track --}}
                            <div class="progress-track">
                                @if ($proj->isMonthlyHours() && $proj->monthly_hours > 0)
                                    @php $mPct = min(100, round((($item['seconds'] / 3600) / $proj->monthly_hours) * 100)); @endphp
                                    <div class="progress-fill" style="width: {{ $mPct }}%"></div>
                                @elseif ($proj->isFixedCost() && $proj->budget_hours > 0)
                                    @php $bPct = min(100, round((($item['seconds'] / 3600) / $proj->budget_hours) * 100)); @endphp
                                    <div class="progress-fill" style="width: {{ $bPct }}%"></div>
                                @else
                                    <div class="progress-fill" style="width: {{ $item['percent'] }}%"></div>
                                @endif
                            </div>

                            <div class="d-flex justify-content-between align-items-center small text-muted">
                                @if ($proj->isMonthlyHours() && $proj->monthly_hours > 0)
                                    <span><strong>{{ round($item['seconds'] / 3600, 1) }}</strong> / {{ $proj->monthly_hours }} hrs quota</span>
                                @elseif ($proj->isFixedCost() && $proj->budget_hours > 0)
                                    <span><strong>{{ round($item['seconds'] / 3600, 1) }}</strong> / {{ $proj->budget_hours }} hrs budget</span>
                                @else
                                    <span><strong>{{ $item['percent'] }}%</strong> of tracked time</span>
                                @endif

                                @if ($item['amount'] > 0)
                                    <span class="fw-bold text-success fs-6 tabular">₹{{ Money::inr($item['amount']) }}</span>
                                @endif
                            </div>

                            @if ($item['unbilled_seconds'] > 0)
                                <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center">
                                    <span class="small text-muted"><i class="bi bi-hourglass-split me-1"></i>{{ \App\Support\Duration::clock($item['unbilled_seconds']) }} unbilled</span>
                                    <a href="{{ route('projects.invoice', $proj) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-receipt me-1"></i> Bill this
                                    </a>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Detailed Time Entries Table --}}
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="h6 fw-semibold text-uppercase text-muted mb-0 tt-section-title">Logged Time Entries</h4>
            @if ($timeEntries->isNotEmpty())
                <a href="{{ route('time.export', request()->all()) }}" class="small text-decoration-none text-muted"><i class="bi bi-download me-1"></i> Export CSV</a>
            @endif
        </div>

        @if ($timeEntries->isEmpty())
            <div class="text-center py-5 border rounded bg-light">
                <i class="bi bi-clock display-6 text-muted mb-2 d-block"></i>
                <h5 class="h6 fw-semibold">No time entries found for this period</h5>
                <p class="small text-muted mb-3 tt-empty-text">
                    Start tracking your project tasks using the <strong>IW-Timer</strong> Windows app or log your hours manually.
                </p>
                <div class="d-flex justify-content-center gap-2">
                    <a href="{{ route('time.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Manual Time</a>
                    <a href="{{ route('projects.create') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-folder-plus me-1"></i> Create Project</a>
                </div>
            </div>
        @else
            <div class="table-responsive border rounded">
                <table class="table table-hover align-middle mb-0">
                    {{-- Columns by width: phones show the project cell (task, date, duration and status under it) and the
                         actions; tablets add Date, Duration and Status; ≥1200 the Task column; ≥1400 Source. --}}
                    <thead class="table-light">
                        <tr class="small text-muted">
                            <th class="d-none d-md-table-cell">Date & Time</th>
                            <th>Project / Client</th>
                            <th class="d-none d-xl-table-cell">Task & Notes</th>
                            <th class="text-end d-none d-md-table-cell">Duration</th>
                            <th class="text-center d-none d-md-table-cell">Status</th>
                            <th class="d-none d-xxl-table-cell">Source</th>
                            <th><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($timeEntries->take(15) as $entry)
                            @php
                                $entryDuration = \App\Support\Duration::clock($entry->elapsedSeconds());
                                $entryTimes = $entry->started_at->format('H:i').' – '.($entry->ended_at ? $entry->ended_at->format('H:i') : 'Now');
                            @endphp
                            <tr>
                                <td class="text-nowrap d-none d-md-table-cell">
                                    <div class="fw-medium">{{ $entry->started_at->format('d M Y') }}</div>
                                    <div class="small text-muted">{{ $entryTimes }}</div>
                                </td>
                                <td>
                                    <a href="{{ route('projects.show', $entry->project) }}" class="fw-medium text-dark text-decoration-none">
                                        {{ $entry->project->name }}
                                    </a>
                                    <div class="small text-muted">{{ $entry->project->client?->name ?? '—' }}</div>
                                    {{-- Below 1200px the task and note sit under the project; phones also get the date, duration and status. --}}
                                    <div class="d-xl-none mt-1">
                                        <div class="small fw-medium">{{ $entry->task }}</div>
                                        @if ($entry->notes)
                                            <div class="small text-muted tt-note">{{ $entry->notes }}</div>
                                        @endif
                                    </div>
                                    {{-- Date and times break apart only below ~340px, so the cell fits at 320. --}}
                                    <div class="d-flex flex-wrap align-items-center column-gap-2 row-gap-1 mt-1 d-md-none">
                                        <span class="cell-sub"><span class="text-nowrap">{{ $entry->started_at->format('d M Y') }} ·</span> <span class="text-nowrap">{{ $entryTimes }}</span></span>
                                        <strong class="small tabular text-nowrap">{{ $entryDuration }} h</strong>
                                        @include('time._status', ['showRunning' => true])
                                    </div>
                                </td>
                                <td class="d-none d-xl-table-cell">
                                    <div class="fw-medium">{{ $entry->task }}</div>
                                    @if ($entry->notes)
                                        <div class="small text-muted tt-note">{{ $entry->notes }}</div>
                                    @endif
                                </td>
                                <td class="text-end fw-bold text-nowrap d-none d-md-table-cell">{{ $entryDuration }} h</td>
                                <td class="text-center d-none d-md-table-cell">@include('time._status', ['showRunning' => true])</td>
                                <td class="d-none d-xxl-table-cell">
                                    @if ($entry->source === 'desktop')
                                        <span class="badge bg-info-subtle text-info border border-info-subtle" title="Tracked from IW-Timer Desktop App">
                                            <i class="bi bi-windows me-1"></i> Desktop
                                        </span>
                                    @else
                                        <span class="badge bg-light text-secondary border">
                                            <i class="bi bi-globe me-1"></i> Web
                                        </span>
                                    @endif
                                </td>
                                <td class="row-actions">
                                    @if (!$entry->isLocked())
                                        <a href="{{ route('time.edit', $entry) }}" class="btn btn-sm" title="Edit" aria-label="Edit time entry: {{ $entry->task }}"><i class="bi bi-pencil"></i></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($timeEntries->count() > 15)
                    <div class="p-2 text-center border-top bg-light">
                        <a href="{{ route('time.index', request()->all()) }}" class="small text-decoration-none fw-semibold">
                            View all {{ $timeEntries->count() }} time entries in Time Tracker <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>

{{-- Regular Dashboard Invoices & Charts --}}
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent invoices</span>
                <a href="{{ route('invoices.index') }}" class="small fw-medium text-decoration-none">View all <i class="bi bi-arrow-right"></i></a>
            </div>
            @if ($recent->isEmpty())
                <div class="empty">
                    <div class="empty-icon"><i class="bi bi-file-earmark-plus"></i></div>
                    <h3>No invoices yet</h3>
                    <p class="small mb-3">Create your first invoice in under a minute.</p>
                    <a href="{{ route('invoices.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New invoice</a>
                </div>
            @else
                {{-- Columns follow the card's width (CSS container query), not the screen's: see .recent-invoices in app-ui.css. --}}
                <div class="table-responsive recent-invoices">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Number</th><th class="ri-wide">Client</th><th class="ri-date">Date</th><th class="text-end">Total</th><th class="ri-wide">Status</th></tr></thead>
                        <tbody>
                        @foreach ($recent as $invoice)
                            <tr data-href="{{ route('invoices.show', $invoice) }}">
                                <td>
                                    <a href="{{ route('invoices.show', $invoice) }}" class="row-link text-nowrap">{{ $invoice->number }}</a>
                                    {{-- Narrow card: the client moves under the number and the status under the total, so the row fits without scrolling. --}}
                                    <div class="small ri-carry">{{ $invoice->buyer['name'] ?? $invoice->client->name }}</div>
                                    <div class="cell-sub">{{ $invoice->typeLabel() }}@if ($invoice->proforma) · <i class="bi bi-files"></i> with proforma @endif</div>
                                </td>
                                <td class="ri-wide">{{ $invoice->buyer['name'] ?? $invoice->client->name }}</td>
                                <td class="ri-date text-nowrap">{{ $invoice->invoice_date->format('d M Y') }}</td>
                                <td class="text-end fw-semibold text-nowrap">
                                    ₹{{ Money::inr($invoice->total) }}
                                    <div class="ri-carry mt-1">@include('invoices._status')</div>
                                </td>
                                <td class="ri-wide">@include('invoices._status')</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Monthly billing</span><span class="badge badge-soft">FY {{ $fyLabel }}</span>
            </div>
            <div class="card-body">
                <div class="bars" role="img" aria-label="Monthly billing chart for FY {{ $fyLabel }}">
                    @foreach ($monthly as $m)
                        <div class="bar {{ $m['current'] ? 'current' : '' }}" style="height: {{ max(2, round($m['total'] / $max * 100)) }}%">
                            <span class="tip">{{ $m['label'] }} · ₹{{ Money::short($m['total']) }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="bars-labels mt-1">@foreach ($monthly as $m)<span>{{ mb_substr($m['label'], 0, 1) }}</span>@endforeach</div>
            </div>
        </div>
        <div class="card">
            <div class="card-header">At a glance</div>
            <div class="card-body">
                <table class="table table-kv small mb-3">
                    <tr><td>Clients</td><td class="text-end fw-semibold">{{ $stats['clients'] }}</td></tr>
                    <tr><td>Documents</td><td class="text-end fw-semibold">{{ $stats['invoices'] }}</td></tr>
                    <tr><td>Active Projects</td><td class="text-end fw-semibold">{{ $allProjects->count() }}</td></tr>
                    <tr><td>Overdue Invoices</td><td class="text-end fw-semibold {{ $stats['overdue_count'] ? 'text-danger' : '' }}">{{ $stats['overdue_count'] }}</td></tr>
                </table>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-light btn-sm text-start" data-bs-toggle="modal" data-bs-target="#quickProjectModal"><i class="bi bi-folder-plus me-2 text-brand"></i>Create a project</button>
                    <a href="{{ route('time.create') }}" class="btn btn-light btn-sm text-start"><i class="bi bi-stopwatch me-2 text-muted"></i>Log task time</a>
                    <a href="{{ route('clients.create') }}" class="btn btn-light btn-sm text-start"><i class="bi bi-person-plus me-2 text-muted"></i>Add a client</a>
                    <a href="{{ route('invoices.export', ['from' => $fyStart]) }}" class="btn btn-light btn-sm text-start"><i class="bi bi-filetype-csv me-2 text-muted"></i>Export this FY to CSV</a>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Quick Project Creation Modal --}}
<div class="modal fade" id="quickProjectModal" tabindex="-1" aria-labelledby="quickProjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="quickProjectModalLabel"><i class="bi bi-folder-plus text-primary me-2"></i> Create New Project</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('projects.store') }}">
                @csrf
                <div class="modal-body pt-3">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label req" for="qp-client">Client</label>
                            <select name="client_id" id="qp-client" class="form-select" required>
                                <option value="">-- Choose Client --</option>
                                @foreach ($allClients as $client)
                                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label req" for="qp-name">Project Name</label>
                            <input type="text" name="name" id="qp-name" class="form-control" placeholder="e.g. Website Redesign, SEO Campaign..." required>
                        </div>
                    </div>

                    {{-- Billing Type Radios --}}
                    <div class="mb-3">
                        <label class="form-label req fw-semibold">Billing Model</label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="card p-2 border cursor-pointer h-100 qp-card border-primary bg-light">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="radio" name="billing_type" value="hourly" checked data-qp-billing>
                                        <strong class="small">1. Hourly Billing</strong>
                                    </div>
                                    <div class="qp-hint text-muted">Bill per hour worked</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card p-2 border cursor-pointer h-100 qp-card">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="radio" name="billing_type" value="monthly_hours" data-qp-billing>
                                        <strong class="small">2. Monthly Retainer</strong>
                                    </div>
                                    <div class="qp-hint text-muted">Fixed monthly hours</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card p-2 border cursor-pointer h-100 qp-card">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="radio" name="billing_type" value="fixed_cost" data-qp-billing>
                                        <strong class="small">3. Fixed Cost</strong>
                                    </div>
                                    <div class="qp-hint text-muted">Total project fee</div>
                                </label>
                            </div>
                        </div>
                    </div>

                    {{-- Dynamic Inputs --}}
                    <div id="qp_fields_hourly" class="qp-field-group p-3 rounded bg-light border mb-3">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label req">Hourly Rate (₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0" name="hourly_rate" class="form-control" placeholder="1500.00" value="1500.00">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="qp_fields_monthly_hours" class="qp-field-group p-3 rounded bg-light border mb-3" hidden>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label req">Monthly Fee (₹)</label>
                                <input type="number" step="0.01" min="0" name="monthly_fee" class="form-control" placeholder="30000.00">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label req">Included Hours/Mo</label>
                                <input type="number" step="0.5" min="0" name="monthly_hours" class="form-control" placeholder="20.0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Overtime Rate (₹/h)</label>
                                <input type="number" step="0.01" min="0" name="hourly_rate_overtime" class="form-control" placeholder="1500.00">
                            </div>
                        </div>
                    </div>

                    <div id="qp_fields_fixed_cost" class="qp-field-group p-3 rounded bg-light border mb-3" hidden>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label req">Total Fixed Cost (₹)</label>
                                <input type="number" step="0.01" min="0" name="fixed_cost" class="form-control" placeholder="100000.00">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Budgeted Hours</label>
                                <input type="number" step="0.5" min="0" name="budget_hours" class="form-control" placeholder="50.0">
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">Time Rounding</label>
                            <select name="rounding_minutes" class="form-select form-select-sm">
                                <option value="0">Exact time</option>
                                <option value="15">Up to 15 minutes</option>
                                <option value="30">Up to 30 minutes</option>
                                <option value="60">Up to 1 hour</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-center">
                            <div class="form-check pt-3">
                                <input type="checkbox" name="billable" value="1" id="qp-billable" class="form-check-input" checked>
                                <label class="form-check-label small fw-medium" for="qp-billable">Enable time tracking</label>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="status" value="active">
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i> Save Project</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('head')
<script nonce="{{ Vite::cspNonce() }}">
function toggleQpBilling(type) {
    document.querySelectorAll('.qp-field-group').forEach(function(el) {
        el.hidden = true;
        el.querySelectorAll('input, select').forEach(function(inp) { inp.disabled = true; });
    });
    var target = document.getElementById('qp_fields_' + type);
    if (target) {
        target.hidden = false;
        target.querySelectorAll('input, select').forEach(function(inp) { inp.disabled = false; });
    }
    document.querySelectorAll('.qp-card').forEach(function(card) {
        var radio = card.querySelector('input[type="radio"]');
        if (radio && radio.value === type) {
            card.classList.add('border-primary', 'bg-light');
            radio.checked = true;
        } else {
            card.classList.remove('border-primary', 'bg-light');
        }
    });
}
document.addEventListener('change', function(e) {
    if (e.target.matches('[data-qp-billing]')) toggleQpBilling(e.target.value);
});
document.addEventListener('DOMContentLoaded', function() {
    toggleQpBilling('hourly');
});
</script>
@endpush
@endsection
