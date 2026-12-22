@extends('layouts.app')
@section('title', $project->name)
@php use App\Support\Duration; use App\Support\Money; @endphp

@section('crumbs')
    <a href="{{ route('projects.index') }}" class="text-decoration-none text-muted">Projects</a> / {{ $project->name }}
@endsection

@section('actions')
    <div class="d-flex gap-2">
        <a href="{{ route('time.create', ['project' => $project->id]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-clock-history"></i><span class="hide-xs"> Log time</span></a>
        <a href="{{ route('projects.invoice', $project) }}" class="btn btn-primary btn-sm"><i class="bi bi-receipt"></i> Bill unbilled time</a>
        <a href="{{ route('projects.edit', $project) }}" class="btn btn-light btn-sm"><i class="bi bi-pencil"></i><span class="hide-xs"> Edit</span></a>
    </div>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Total Time</div>
            <div class="h4 fw-bold mb-0">{{ Duration::clock($totals['total']) }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
            <div class="small text-muted">{{ Duration::hours($totals['total']) }} hours</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Unbilled Time</div>
            <div class="h4 fw-bold text-warning mb-0">{{ Duration::clock($totals['unbilled']) }} <span class="fs-6 fw-normal text-muted">hrs</span></div>
            <div class="small text-muted">{{ $totals['unbilled_count'] }} {{ \Illuminate\Support\Str::plural('entry', $totals['unbilled_count']) }}</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Billing Model</div>
            <div class="h5 fw-bold mb-0">
                @if ($project->isHourly())
                    <span class="text-success">₹{{ number_format($project->hourly_rate, 2) }}</span> <span class="fs-6 fw-normal text-muted">/hr</span>
                @elseif ($project->isMonthlyHours())
                    <span class="text-primary">₹{{ number_format($project->monthly_fee, 2) }}</span> <span class="fs-6 fw-normal text-muted">/mo</span>
                @elseif ($project->isFixedCost())
                    <span class="text-indigo">₹{{ number_format($project->fixed_cost, 2) }}</span> <span class="fs-6 fw-normal text-muted">fixed</span>
                @endif
            </div>
            <div class="small text-muted">
                @if ($project->isHourly())
                    Hourly Billing
                @elseif ($project->isMonthlyHours())
                    {{ $project->monthly_hours }}h included / mo
                @elseif ($project->isFixedCost())
                    {{ $project->budget_hours ? $project->budget_hours.'h budget' : 'Fixed Cost' }}
                @endif
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Client</div>
            <div class="h5 fw-bold text-truncate mb-0">{{ $project->client?->name ?? 'None' }}</div>
            <div class="small text-muted">{{ $project->status === 'active' ? 'Active' : 'Archived' }}</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Tracked Time Entries</span>
        <a href="{{ route('time.create', ['project' => $project->id]) }}" class="small text-decoration-none fw-medium"><i class="bi bi-plus-lg"></i> Add entry</a>
    </div>
    @if ($entries->isEmpty())
        <div class="p-5 text-center text-muted">
            <i class="bi bi-clock display-6 mb-2 d-block"></i>
            <div>No time tracked for this project yet.</div>
            <a href="{{ route('time.create', ['project' => $project->id]) }}" class="btn btn-sm btn-primary mt-2">Log hours</a>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr class="small text-muted">
                        <th>Date & Time</th>
                        <th>Task</th>
                        <th class="text-end">Duration</th>
                        <th class="text-center">Billable</th>
                        <th>Invoice</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $e)
                        <tr>
                            <td class="text-nowrap">
                                <div class="fw-medium">{{ $e->started_at->format('d M Y') }}</div>
                                <div class="small text-muted">{{ $e->started_at->format('H:i') }} – {{ $e->ended_at ? $e->ended_at->format('H:i') : 'running' }}</div>
                            </td>
                            <td>
                                <div>{{ $e->task }}</div>
                                @if ($e->notes)<div class="small text-muted">{{ $e->notes }}</div>@endif
                            </td>
                            <td class="text-end fw-bold text-nowrap">{{ Duration::clock($e->elapsedSeconds()) }} h</td>
                            <td class="text-center">
                                @if ($e->billable)
                                    <span class="badge bg-success-subtle text-success">Yes</span>
                                @else
                                    <span class="badge bg-light text-muted border">No</span>
                                @endif
                            </td>
                            <td>
                                @if ($e->invoice)
                                    <a href="{{ route('invoices.show', $e->invoice) }}" class="badge bg-secondary-subtle text-secondary text-decoration-none">
                                        {{ $e->invoice->number }}
                                    </a>
                                @else
                                    <span class="text-muted small">Unbilled</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @if (!$e->isLocked())
                                    <a href="{{ route('time.edit', $e) }}" class="btn btn-sm btn-link text-muted p-0 me-2"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('time.destroy', $e) }}" class="d-inline" onsubmit="return confirm('Delete this time entry?');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-link text-danger p-0"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($entries->hasPages())
            <div class="p-2 border-top">{{ $entries->links() }}</div>
        @endif
    @endif
</div>
@endsection
