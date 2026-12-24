@extends('layouts.app')
@section('title', 'Time Tracker')
@php use App\Support\Duration; use App\Support\Money; @endphp

@section('crumbs')
    {{ $period->label() }}
@endsection

@section('actions')
    @php $reportMonth = \App\Support\TimePeriod::make('month', $period->start); @endphp
    <div class="d-flex gap-2">
        <a href="{{ route('time.weekly', array_merge(request()->only(['project_id', 'billing', 'client_id']), ['from' => $reportMonth->start->toDateString(), 'to' => $reportMonth->lastDay()->toDateString()])) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-calendar-week"></i><span class="d-none d-sm-inline"> Weekly report</span></a>
        <a href="{{ route('time.export', request()->all()) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i><span class="d-none d-sm-inline"> Export CSV</span></a>
        <a href="{{ route('time.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline"> Log time</span></a>
    </div>
@endsection

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2" data-time-toolbar>
        <div class="btn-group btn-group-sm">
            <a href="{{ route('time.index', array_merge(request()->query(), ['period' => 'week', 'date' => $period->start->toDateString()])) }}" class="btn {{ $period->type === 'week' ? 'btn-primary' : 'btn-outline-secondary' }}">Week</a>
            <a href="{{ route('time.index', array_merge(request()->query(), ['period' => 'month', 'date' => $period->start->toDateString()])) }}" class="btn {{ $period->type === 'month' ? 'btn-primary' : 'btn-outline-secondary' }}">Month</a>
        </div>
        <div class="btn-group btn-group-sm">
            <a href="{{ route('time.index', array_merge(request()->query(), ['date' => $period->previous()->start->toDateString()])) }}" class="btn btn-outline-secondary" title="Previous"><i class="bi bi-chevron-left"></i></a>
            <a href="{{ route('time.index', array_merge(request()->query(), ['date' => now()->toDateString()])) }}" class="btn btn-outline-secondary">Today</a>
            <a href="{{ route('time.index', array_merge(request()->query(), ['date' => $period->next()->start->toDateString()])) }}" class="btn btn-outline-secondary" title="Next"><i class="bi bi-chevron-right"></i></a>
        </div>
        <span class="fw-semibold ms-1">{{ $period->label() }}</span>
    </div>

    @if ($summary['running'])
        <div class="tt-badge-pulse" data-running-timer data-started="{{ $summary['running']->started_at->timestamp }}">
            <span class="dot"></span>
            <span><strong>RECORDING:</strong> {{ $summary['running']->project->name }} · {{ $summary['running']->task }}</span>
            <span class="badge bg-white text-success border border-success-subtle ms-1 font-monospace" data-live-clock>{{ \App\Support\Duration::clock($summary['running']->elapsedSeconds()) }}</span>
        </div>
    @endif
</div>

{{-- Filters --}}
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" action="{{ route('time.index') }}" class="row g-2 align-items-center">
            <input type="hidden" name="period" value="{{ $period->type }}">
            <input type="hidden" name="date" value="{{ $period->start->toDateString() }}">
            <div class="col-sm-auto">
                <select name="project_id" class="form-select form-select-sm" data-autosubmit>
                    <option value="">All Projects</option>
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->client?->name ? $p->client->name.' · ' : '' }}{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-auto">
                <select name="billing" class="form-select form-select-sm" data-autosubmit>
                    <option value="">All Billing</option>
                    @foreach (\App\Http\Controllers\TimeEntryController::BILLING_FILTERS as $k => $v)
                        <option value="{{ $k }}" {{ request('billing') === $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            @if (request()->hasAny(['project_id', 'billing', 'client_id']))
                <div class="col-auto">
                    <a href="{{ route('time.index', ['period' => $period->type, 'date' => $period->start->toDateString()]) }}" class="btn btn-sm btn-link text-decoration-none">Clear filters</a>
                </div>
            @endif
        </form>
    </div>
</div>

{{-- Summary cards --}}
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Total Time</div>
            <div class="h4 fw-bold mb-0">{{ Duration::clock($summary['total']) }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
            <div class="small text-muted">{{ $summary['count'] }} entries</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Billable Time</div>
            <div class="h4 fw-bold text-success mb-0">{{ Duration::clock($summary['billable']) }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
            <div class="small text-muted">₹{{ Money::inr($summary['amount']) }}</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Unbilled Amount</div>
            <div class="h4 fw-bold text-primary mb-0">₹{{ Money::inr($summary['unbilled_amount']) }}</div>
            <div class="small text-muted">Ready to invoice</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Active Projects</div>
            <div class="h4 fw-bold mb-0">{{ $byProject->count() }}</div>
            <div class="small text-muted">in this {{ $period->type }}</div>
        </div>
    </div>
</div>

{{-- Entries table --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Time Entries</span>
        @if ($billingUrl)
            <a href="{{ $billingUrl }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-receipt me-1"></i>Select logs to bill</a>
        @endif
    </div>
    @if ($entries->isEmpty())
        <div class="p-5 text-center text-muted">
            <i class="bi bi-clock display-6 mb-2 d-block"></i>
            <div>No time entries for this {{ $period->type }}.</div>
            <a href="{{ route('time.create') }}" class="btn btn-sm btn-primary mt-2"><i class="bi bi-plus-lg me-1"></i> Add entry</a>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                {{-- Columns by width: phones show the project cell (task, date, duration and billing under it) and the
                     actions; tablets add Date, Duration and Billable; ≥1200 the Task column; ≥1400 Source. --}}
                <thead>
                    <tr class="small text-muted">
                        <th class="d-none d-md-table-cell">Date & Time</th>
                        <th>Project & Client</th>
                        <th class="d-none d-xl-table-cell">Task</th>
                        <th class="text-end d-none d-md-table-cell">Duration</th>
                        <th class="text-center d-none d-md-table-cell">Billable</th>
                        <th class="d-none d-xxl-table-cell">Source</th>
                        <th><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $e)
                        @php
                            $entryDuration = Duration::clock($e->elapsedSeconds());
                            $entryTimes = $e->started_at->format('H:i').' – '.($e->ended_at ? $e->ended_at->format('H:i') : 'running');
                        @endphp
                        <tr>
                            <td class="text-nowrap d-none d-md-table-cell">
                                <div class="fw-medium">{{ $e->started_at->format('d M Y') }}</div>
                                <div class="small text-muted">{{ $entryTimes }}</div>
                            </td>
                            <td>
                                <a href="{{ route('projects.show', $e->project) }}" class="fw-medium text-dark text-decoration-none">{{ $e->project->name }}</a>
                                <div class="small text-muted">{{ $e->project->client?->name }}</div>
                                {{-- Below 1200px the task and notes sit under the project; phones also get the date, duration and billing. --}}
                                <div class="small d-xl-none mt-1">
                                    <div>{{ $e->task }}</div>
                                    @if ($e->notes)<div class="text-muted">{{ $e->notes }}</div>@endif
                                </div>
                                <div class="d-flex flex-wrap align-items-center column-gap-2 row-gap-1 mt-1 d-md-none">
                                    {{-- Date and times break apart only on the narrowest phones, so the cell fits at 320. --}}
                                    <span class="cell-sub"><span class="text-nowrap">{{ $e->started_at->format('d M Y') }} ·</span> <span class="text-nowrap">{{ $entryTimes }}</span></span>
                                    <strong class="small tabular text-nowrap">{{ $entryDuration }} h</strong>
                                    @include('time._status', ['entry' => $e])
                                </div>
                            </td>
                            <td class="d-none d-xl-table-cell">
                                <div>{{ $e->task }}</div>
                                @if ($e->notes)<div class="small text-muted">{{ $e->notes }}</div>@endif
                            </td>
                            <td class="text-end fw-bold text-nowrap d-none d-md-table-cell">{{ $entryDuration }} h</td>
                            <td class="text-center d-none d-md-table-cell">@include('time._status', ['entry' => $e])</td>
                            <td class="d-none d-xxl-table-cell">
                                @if ($e->source === 'desktop')
                                    <span class="badge bg-info-subtle text-info border border-info-subtle"><i class="bi bi-windows me-1"></i> Desktop</span>
                                @else
                                    <span class="badge bg-light text-secondary border">Web</span>
                                @endif
                            </td>
                            <td class="row-actions">
                                @if (!$e->isLocked())
                                    <a href="{{ route('time.edit', $e) }}" class="btn btn-sm" title="Edit" aria-label="Edit time entry: {{ $e->task }}"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('time.destroy', $e) }}" class="d-inline" data-confirm="{{ $entryDuration }} h on {{ $e->started_at->format('d M Y') }} for “{{ $e->task }}” will be removed." data-confirm-title="Delete this time entry?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm text-danger" title="Delete" aria-label="Delete time entry: {{ $e->task }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
