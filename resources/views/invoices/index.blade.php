@extends('layouts.app')
@section('title', 'Invoices')
@php
    use App\Models\Invoice;
    use App\Support\Money;
    $filterKeys = ['q', 'profile_id', 'client_id', 'type', 'status', 'from', 'to'];
    $activeFilters = collect(request()->only($filterKeys))->filter(fn ($v) => filled($v))->count();
    $statusTabs = ['' => 'All', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'draft' => 'Draft'];
@endphp

@section('actions')
    <a href="{{ route('invoices.export', request()->query()) }}" class="btn btn-light btn-sm"><i class="bi bi-download"></i><span class="hide-xs"> Export CSV</span></a>
    <a href="{{ route('invoices.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i><span class="hide-xs"> New invoice</span></a>
@endsection

@section('content')
<ul class="nav doc-tabs mb-3">
    @foreach ($statusTabs as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ (string) request('status') === $key ? 'active' : '' }}"
               href="{{ route('invoices.index', array_filter(array_merge(request()->except('page', 'status'), ['status' => $key]))) }}">{{ $label }}</a>
        </li>
    @endforeach
</ul>

<div class="card mb-3 filters">
    <div class="card-body py-3">
        <form class="row g-2 align-items-end" method="GET">
            @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="f-q">Search</label>
                <input id="f-q" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Number, client or PO">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f-biz">Business</label>
                <select id="f-biz" name="profile_id" class="form-select form-select-sm">
                    <option value="">All businesses</option>
                    @foreach ($profiles as $p)<option value="{{ $p->id }}" @selected(request('profile_id') == $p->id)>{{ $p->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f-client">Client</label>
                <select id="f-client" name="client_id" class="form-select form-select-sm">
                    <option value="">All clients</option>
                    @foreach ($clients as $c)<option value="{{ $c->id }}" @selected(request('client_id') == $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-1">
                <label class="form-label" for="f-type">Type</label>
                <select id="f-type" name="type" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach (Invoice::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f-from">Date from</label>
                <input id="f-from" type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-4 col-xl-1">
                <label class="form-label" for="f-to">to</label>
                <input id="f-to" type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-4 col-xl-1 d-flex gap-1">
                <button class="btn btn-sm btn-dark flex-fill" title="Apply filters"><i class="bi bi-funnel"></i> <span class="d-xl-none">Apply</span></button>
                @if ($activeFilters)
                    <a href="{{ route('invoices.index') }}" class="btn btn-sm btn-light" title="Clear filters" aria-label="Clear filters"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="summary-strip mb-2 px-1">
    <span><strong>{{ number_format($summary['count']) }}</strong> {{ \Illuminate\Support\Str::plural('document', $summary['count']) }}</span>
    <span>Billed <strong>₹{{ Money::inr($summary['total']) }}</strong></span>
    <span>GST <strong>₹{{ Money::inr($summary['tax']) }}</strong></span>
    @if ($activeFilters)<span class="ms-auto"><i class="bi bi-funnel-fill"></i> {{ $activeFilters }} {{ \Illuminate\Support\Str::plural('filter', $activeFilters) }} applied</span>@endif
</div>

<div class="card">
    @if ($invoices->isEmpty())
        <div class="empty">
            <div class="empty-icon"><i class="bi bi-search"></i></div>
            @if ($activeFilters)
                <h3>No invoices match these filters</h3>
                <p class="small mb-3">Try a wider date range or clear the filters.</p>
                <a href="{{ route('invoices.index') }}" class="btn btn-light btn-sm">Clear filters</a>
            @else
                <h3>No invoices yet</h3>
                <p class="small mb-3">Your invoices, proformas and tax invoices will show up here.</p>
                <a href="{{ route('invoices.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New invoice</a>
            @endif
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr>
                    <th>Number</th><th>Client</th><th class="hide-xs">Date</th><th class="d-none d-xl-table-cell">Business</th>
                    <th class="text-end d-none d-lg-table-cell">Taxable</th><th class="text-end d-none d-lg-table-cell">GST</th>
                    <th class="text-end">Total</th><th>Status</th><th><span class="visually-hidden">Actions</span></th>
                </tr></thead>
                <tbody>
                @foreach ($invoices as $invoice)
                    <tr data-href="{{ route('invoices.show', $invoice) }}">
                        <td>
                            <a href="{{ route('invoices.show', $invoice) }}" class="row-link">{{ $invoice->number }}</a>
                            <div class="cell-sub">
                                {{ $invoice->typeLabel() }}@if ($invoice->is_gst) · GST @endif
                                @if ($invoice->proforma) · <span title="Has proforma dated {{ $invoice->proforma->invoice_date->format('d M Y') }}"><i class="bi bi-files"></i> with proforma</span>@endif
                            </div>
                        </td>
                        <td>{{ $invoice->buyer['name'] ?? $invoice->client->name }}</td>
                        <td class="text-nowrap hide-xs">{{ $invoice->invoice_date->format('d M Y') }}
                            @if ($invoice->due_date)<div class="cell-sub {{ $invoice->isOverdue() ? 'text-danger' : '' }}">Due {{ $invoice->due_date->format('d M') }}</div>@endif</td>
                        <td class="small d-none d-xl-table-cell">{{ $invoice->profile->name }}</td>
                        <td class="text-end d-none d-lg-table-cell">{{ Money::inr($invoice->subtotal) }}</td>
                        <td class="text-end d-none d-lg-table-cell text-muted">{{ Money::inr($invoice->taxTotal()) }}</td>
                        <td class="text-end fw-semibold text-nowrap">₹{{ Money::inr($invoice->total) }}</td>
                        <td>@include('invoices._status')</td>
                        <td class="row-actions">
                            <a href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-sm" title="Download PDF" aria-label="Download PDF"><i class="bi bi-download"></i></a>
                            <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-sm" title="Edit" aria-label="Edit"><i class="bi bi-pencil"></i></a>
                        </td>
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
@endsection
