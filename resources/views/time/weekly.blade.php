@extends('layouts.app')
@section('title', 'Weekly Time Report')
@php use App\Support\Duration; use App\Support\WeeklyTimeReport; @endphp

@section('crumbs')
    <a href="{{ route('time.index') }}" class="text-decoration-none text-muted">Time Tracker</a> / {{ $report->label() }}
@endsection

@section('actions')
    <a href="{{ route('time.weekly.export', array_merge(request()->query(), ['from' => $report->from->toDateString(), 'to' => $report->to->toDateString()])) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i><span class="d-none d-sm-inline"> Export CSV</span></a>
@endsection

@section('content')
{{-- Range and filters --}}
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" action="{{ route('time.weekly') }}" class="row g-2 align-items-end">
            @if (request('client_id'))
                <input type="hidden" name="client_id" value="{{ request('client_id') }}">
            @endif
            <div class="col-6 col-sm-auto">
                <label class="form-label small text-muted mb-1" for="wr-from">From</label>
                <input type="date" name="from" id="wr-from" value="{{ $report->from->toDateString() }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-6 col-sm-auto">
                <label class="form-label small text-muted mb-1" for="wr-to">To</label>
                <input type="date" name="to" id="wr-to" value="{{ $report->to->toDateString() }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-sm-auto">
                <label class="form-label small text-muted mb-1" for="wr-project">Project</label>
                <select name="project_id" id="wr-project" class="form-select form-select-sm">
                    <option value="">All Projects</option>
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->client?->name ? $p->client->name.' · ' : '' }}{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-auto">
                <label class="form-label small text-muted mb-1" for="wr-billing">Billing</label>
                <select name="billing" id="wr-billing" class="form-select form-select-sm">
                    <option value="">All Billing</option>
                    @foreach (\App\Http\Controllers\TimeEntryController::BILLING_FILTERS as $k => $v)
                        <option value="{{ $k }}" {{ request('billing') === $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">Show</button>
            </div>
        </form>
        <div class="small text-muted mt-2">Weeks start on the From date: a report from a Wednesday has Wednesday to Tuesday weeks. The last week ends on the To date.</div>
    </div>
</div>

@if ($report->shortened)
    <div class="alert alert-warning py-2 small">A report covers at most {{ WeeklyTimeReport::MAX_WEEKS }} weeks, so it ends on {{ $report->to->format('j M Y') }}.</div>
@endif

{{-- Summary cards --}}
<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="card p-3">
            <div class="text-muted small">Total Time</div>
            <div class="h4 fw-bold mb-0">{{ Duration::clock($total) }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
            <div class="small text-muted">{{ $count }} {{ str('entry')->plural($count) }}</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card p-3">
            <div class="text-muted small">Billable Time</div>
            <div class="h4 fw-bold text-success mb-0">{{ Duration::clock($billable) }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
            <div class="small text-muted">{{ Duration::clock($total - $billable) }} h non-billable</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card p-3">
            <div class="text-muted small">Weeks</div>
            <div class="h4 fw-bold mb-0">{{ count($weeks) }}</div>
            <div class="small text-muted">{{ Duration::clock(intdiv($total, max(1, count($weeks)))) }} h a week on average</div>
        </div>
    </div>
</div>

{{-- Weeks --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Hours and Tasks by Week</span>
        @if ($billingUrl)
            <a href="{{ $billingUrl }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-receipt me-1"></i>Select logs to bill</a>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr class="small text-muted">
                    <th>Week</th>
                    <th>Tasks</th>
                    <th class="text-end">Hours</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        <td class="text-nowrap align-top">
                            <div class="fw-medium">Week {{ $week['number'] }}</div>
                            <div class="small text-muted">{{ WeeklyTimeReport::rangeLabel($week['start'], $week['last']) }}</div>
                            @if ($week['days'] < 7)
                                <div class="small text-muted">{{ $week['days'] }} {{ str('day')->plural($week['days']) }}</div>
                            @endif
                        </td>
                        <td class="align-top w-100">
                            @forelse ($week['tasks'] as $task)
                                <div class="d-flex justify-content-between gap-3 {{ $loop->last ? '' : 'mb-1' }}">
                                    <span>
                                        {{ $task['task'] }}
                                        @if ($showProject && $task['project'])
                                            <span class="small text-muted">· {{ $task['project']->name }}</span>
                                        @endif
                                    </span>
                                    <span class="small text-muted text-nowrap">{{ Duration::clock($task['seconds']) }} h</span>
                                </div>
                            @empty
                                <span class="small text-muted">No time tracked.</span>
                            @endforelse
                        </td>
                        <td class="text-end text-nowrap align-top">
                            <div class="fw-bold">{{ Duration::clock($week['seconds']) }} h</div>
                            @if ($week['billable_seconds'] !== $week['seconds'])
                                <div class="small text-muted">{{ Duration::clock($week['billable_seconds']) }} h billable</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2">Total</th>
                    <th class="text-end text-nowrap">{{ Duration::clock($total) }} h</th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
