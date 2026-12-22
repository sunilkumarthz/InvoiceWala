@extends('layouts.app')
@section('title', 'Projects')
@php use App\Support\Duration; @endphp

@section('actions')
    <a href="{{ route('projects.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline"> New Project</span></a>
@endsection

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group btn-group-sm">
        <a href="{{ route('projects.index', ['status' => 'active']) }}" class="btn {{ $status === 'active' ? 'btn-primary' : 'btn-outline-secondary' }}">Active ({{ $counts['active'] ?? 0 }})</a>
        <a href="{{ route('projects.index', ['status' => 'archived']) }}" class="btn {{ $status === 'archived' ? 'btn-primary' : 'btn-outline-secondary' }}">Archived ({{ $counts['archived'] ?? 0 }})</a>
    </div>

    <form method="GET" action="{{ route('projects.index') }}" class="d-flex gap-2">
        <input type="hidden" name="status" value="{{ $status }}">
        <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search projects…" style="max-width: 200px;">
        <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
    </form>
</div>

<div class="card">
    @if ($projects->isEmpty())
        <div class="p-5 text-center text-muted">
            <i class="bi bi-folder display-6 mb-2 d-block"></i>
            <div>No {{ $status }} projects found.</div>
            <a href="{{ route('projects.create') }}" class="btn btn-sm btn-primary mt-2"><i class="bi bi-plus-lg me-1"></i> Create first project</a>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr class="small text-muted">
                        <th>Project</th>
                        <th>Client</th>
                        <th>Billing Model</th>
                        <th class="text-end">Rate / Value</th>
                        <th class="text-end">Unbilled Time</th>
                        <th class="text-end">Total Tracked</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($projects as $project)
                        <tr>
                            <td>
                                <a href="{{ route('projects.show', $project) }}" class="fw-semibold text-dark text-decoration-none">{{ $project->name }}</a>
                                @if ($project->code)<span class="badge bg-light text-muted border ms-1">{{ $project->code }}</span>@endif
                            </td>
                            <td>{{ $project->client?->name ?? '—' }}</td>
                            <td>
                                @if ($project->isHourly())
                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-clock me-1"></i> Hourly</span>
                                @elseif ($project->isMonthlyHours())
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-calendar-check me-1"></i> Monthly ({{ $project->monthly_hours }}h)</span>
                                @elseif ($project->isFixedCost())
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle"><i class="bi bi-briefcase me-1"></i> Fixed Cost</span>
                                @else
                                    <span class="badge bg-light text-muted border">{{ $project->billingTypeLabel() }}</span>
                                @endif
                            </td>
                            <td class="text-end fw-medium">
                                @if ($project->isHourly())
                                    ₹{{ number_format($project->hourly_rate, 2) }}<span class="text-muted small">/hr</span>
                                @elseif ($project->isMonthlyHours())
                                    ₹{{ number_format($project->monthly_fee, 2) }}<span class="text-muted small">/mo</span>
                                @elseif ($project->isFixedCost())
                                    ₹{{ number_format($project->fixed_cost, 2) }}<span class="text-muted small"> fixed</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($project->unbilled_seconds > 0)
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">{{ Duration::clock($project->unbilled_seconds) }} h</span>
                                @else
                                    <span class="text-muted">0:00</span>
                                @endif
                            </td>
                            <td class="text-end fw-semibold text-nowrap">{{ Duration::clock($project->total_seconds ?? 0) }} h</td>
                            <td class="text-end">
                                <a href="{{ route('projects.invoice', $project) }}" class="btn btn-sm btn-outline-primary py-0 px-2 me-1" title="Bill unbilled time"><i class="bi bi-receipt"></i> Bill</a>
                                <a href="{{ route('projects.edit', $project) }}" class="btn btn-sm btn-link text-muted p-0" title="Edit"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($projects->hasPages())
            <div class="p-2 border-top">{{ $projects->links() }}</div>
        @endif
    @endif
</div>
@endsection
