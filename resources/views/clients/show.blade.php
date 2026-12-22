@extends('layouts.app')
@section('title', $client->name)
@section('crumbs')<a href="{{ route('clients.index') }}">Clients</a>@endsection
@php use App\Support\Money; @endphp

@section('actions')
    <a href="{{ route('clients.edit', $client) }}" class="btn btn-light btn-sm"><i class="bi bi-pencil"></i><span class="hide-xs"> Edit</span></a>
    <a href="{{ route('projects.create', ['client' => $client->id]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-folder-plus"></i><span class="hide-xs"> Add Project</span></a>
    <a href="{{ route('invoices.create', ['client' => $client->id]) }}" class="btn btn-primary btn-sm"><i class="bi bi-file-earmark-plus"></i><span class="hide-xs"> New invoice</span></a>
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="biz-initial">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</span>
                    <div class="min-w-0">
                        <div class="fw-semibold">{{ $client->name }}</div>
                        <div class="small text-muted">{{ $client->state ?: 'State not set' }}</div>
                    </div>
                </div>
                @if ($client->address)
                    <div class="section-title">Address</div>
                    <div class="small mb-3" style="white-space: pre-line">{{ $client->address }}</div>
                @endif
                <div class="section-title">Details</div>
                <table class="table table-kv small mb-0">
                    <tr><td>GSTIN</td><td class="font-monospace">{{ $client->gstin ?: '—' }}</td></tr>
                    <tr><td>PAN</td><td class="font-monospace">{{ $client->pan ?: '—' }}</td></tr>
                    <tr><td>Phone</td><td>@if ($client->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $client->phone) }}">{{ $client->phone }}</a>@else — @endif</td></tr>
                    <tr><td>Email</td><td class="text-break">@if ($client->email)<a href="mailto:{{ $client->email }}">{{ $client->email }}</a>@else — @endif</td></tr>
                </table>
            </div>
        </div>

        {{-- Client Projects Card --}}
        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center py-2">
                <span class="fw-semibold small"><i class="bi bi-folder me-1 text-primary"></i> Projects ({{ $projects->count() }})</span>
                <a href="{{ route('projects.create', ['client' => $client->id]) }}" class="btn btn-sm btn-link text-decoration-none p-0" style="font-size: 0.8rem;"><i class="bi bi-plus-lg"></i> Add</a>
            </div>
            <div class="card-body p-2">
                @if ($projects->isEmpty())
                    <div class="text-center py-3 text-muted small">
                        <div>No projects for this client yet.</div>
                        <a href="{{ route('projects.create', ['client' => $client->id]) }}" class="btn btn-sm btn-outline-primary mt-2 py-0 px-2" style="font-size: 0.78rem;"><i class="bi bi-plus-lg me-1"></i> Add Project</a>
                    </div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($projects as $p)
                            <a href="{{ route('projects.show', $p) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center px-2 py-2 border-0 rounded mb-1">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-dark text-truncate small">{{ $p->name }}</div>
                                    <div class="small text-muted" style="font-size: 0.72rem;">
                                        @if ($p->isHourly())
                                            ₹{{ number_format($p->hourly_rate, 2) }}/hr
                                        @elseif ($p->isMonthlyHours())
                                            Monthly ({{ $p->monthly_hours }}h)
                                        @elseif ($p->isFixedCost())
                                            Fixed (₹{{ number_format($p->fixed_cost, 0) }})
                                        @endif
                                    </div>
                                </div>
                                <span class="badge bg-light text-dark border small text-nowrap ms-2">
                                    {{ \App\Support\Duration::clock($p->total_seconds ?? 0) }} h
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Invoices</div>
            @if ($invoices->isEmpty())
                <div class="empty">
                    <div class="empty-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <h3>No invoices for this client yet</h3>
                    <a href="{{ route('invoices.create', ['client' => $client->id]) }}" class="btn btn-primary btn-sm mt-2"><i class="bi bi-plus-lg"></i> New invoice</a>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Number</th><th class="hide-xs">Date</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach ($invoices as $invoice)
                            <tr data-href="{{ route('invoices.show', $invoice) }}">
                                <td>
                                    <a href="{{ route('invoices.show', $invoice) }}" class="row-link">{{ $invoice->number }}</a>
                                    <div class="cell-sub">{{ $invoice->typeLabel() }}@if ($invoice->proforma) · <i class="bi bi-files"></i> with proforma @endif</div>
                                </td>
                                <td class="hide-xs text-nowrap">{{ $invoice->invoice_date->format('d M Y') }}</td>
                                <td class="text-end fw-semibold text-nowrap">₹{{ Money::inr($invoice->total) }}</td>
                                <td>@include('invoices._status')</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if ($invoices->hasPages())
            <div class="mt-3">{{ $invoices->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
</div>
@endsection
