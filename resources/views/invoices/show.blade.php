@extends('layouts.app')
@php
    use App\Support\Money;
    $proforma = $group->firstWhere('type', 'proforma');
    $final = $group->first(fn ($d) => $d->type !== 'proforma');
    $headline = $final ?? $proforma;
    $showTabs = (bool) $proforma; // a proforma always gets the Proforma / Invoice tab pair
@endphp
@section('title', ($final ? $final->typeLabel() : 'Proforma Invoice').' '.$headline->number)
@section('crumbs')
    <a href="{{ route('invoices.index') }}">Invoices</a> / {{ $headline->buyer['name'] ?? $headline->client->name }}
@endsection

@section('content')
@if ($showTabs)
    <ul class="nav doc-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $invoice->id === $proforma->id ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-proforma" type="button" role="tab">
                <i class="bi bi-file-earmark-text"></i> Proforma Invoice
                <span class="small text-muted ms-1">{{ $proforma->invoice_date->format('d M Y') }}</span>
                @include('invoices._status', ['invoice' => $proforma])
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $final && $invoice->id === $final->id ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-invoice" type="button" role="tab">
                <i class="bi bi-receipt"></i> {{ $final ? $final->typeLabel() : 'Invoice' }}
                @if ($final)
                    <span class="small text-muted ms-1">{{ $final->invoice_date->format('d M Y') }}</span>
                    @include('invoices._status', ['invoice' => $final])
                @else
                    <span class="badge badge-soft ms-1">Not created yet</span>
                @endif
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade {{ $invoice->id === $proforma->id ? 'show active' : '' }}" id="tab-proforma" role="tabpanel">
            @include('invoices._document', ['doc' => $proforma, 'active' => $invoice->id === $proforma->id])
        </div>
        <div class="tab-pane fade {{ $final && $invoice->id === $final->id ? 'show active' : '' }}" id="tab-invoice" role="tabpanel">
            @if ($final)
                @include('invoices._document', ['doc' => $final, 'active' => $invoice->id === $final->id])
            @else
                <div class="card">
                    <div class="empty">
                        <div class="empty-icon"><i class="bi bi-receipt"></i></div>
                        <h3>No final invoice yet</h3>
                        <p class="small mb-4">
                            Once the client confirms, convert this proforma into the final invoice.<br>
                            It keeps the same number ({{ $proforma->number }}), client and items.
                        </p>
                        <form method="POST" action="{{ route('invoices.convert', $proforma) }}" class="row g-2 justify-content-center text-start mx-auto convert-form">
                            @csrf
                            <div class="col-sm-6">
                                <label class="form-label" for="conv-po">PO number</label>
                                <input id="conv-po" name="po_number" maxlength="100" value="{{ old('po_number', $proforma->po_number) }}" class="form-control" placeholder="From the client's PO">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="conv-date">Invoice date</label>
                                <input id="conv-date" type="date" name="invoice_date" value="{{ old('invoice_date', today()->format('Y-m-d')) }}" class="form-control" required>
                            </div>
                            <div class="col-12 small text-muted" id="conv-due" data-days="{{ \App\Support\DueDate::DAYS }}">
                                Due date: <strong>{{ \App\Support\DueDate::from(today())->format('D, d M Y') }}</strong> (1 week later, Monday if that is a weekend)
                            </div>
                            <div class="col-12 text-center mt-3">
                                <button class="btn btn-primary"><i class="bi bi-arrow-right-circle"></i> Convert to invoice</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
@else
    @include('invoices._document', ['doc' => $invoice, 'active' => true])
@endif
@endsection

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
    // Live due date preview on the convert form (same rule as App\Support\DueDate).
    (function () {
        var date = document.getElementById('conv-date'), out = document.getElementById('conv-due');
        if (!date || !out) return;
        date.addEventListener('change', function () {
            var p = (date.value || '').split('-').map(Number);
            if (!p[0]) return;
            var d = new Date(p[0], p[1] - 1, p[2] + parseInt(out.dataset.days, 10));
            if (d.getDay() === 6) d.setDate(d.getDate() + 2);
            if (d.getDay() === 0) d.setDate(d.getDate() + 1);
            out.querySelector('strong').textContent = d.toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }).replace(/,/g, '');
        });
    })();

    // Load each tab's preview only when the tab is opened.
    document.querySelectorAll('.doc-tabs [data-bs-toggle="tab"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            var frame = document.querySelector(btn.dataset.bsTarget + ' iframe[data-src]');
            if (frame) { frame.src = frame.dataset.src; frame.removeAttribute('data-src'); }
        });
    });
</script>
@endpush
