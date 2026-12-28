{{-- One document (proforma or invoice) inside the tabbed detail page. Expects $doc and $active. --}}
@php use App\Models\Invoice; use App\Support\Money; $kind = $doc->type === 'proforma' ? 'proforma' : 'invoice'; @endphp
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('invoices.pdf', $doc) }}" class="btn btn-dark btn-sm"><i class="bi bi-download"></i> Download PDF</a>
    <a href="{{ route('invoices.pdf', [$doc, 'inline' => 1]) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm"><i class="bi bi-box-arrow-up-right"></i> Open PDF</a>
    <button type="button" class="btn btn-light btn-sm" data-print-frame="#preview-{{ $doc->id }}" data-print-title="{{ pathinfo($doc->fileName(), PATHINFO_FILENAME) }}"><i class="bi bi-printer"></i> Print</button>
    <a href="{{ route('invoices.edit', $doc) }}" class="btn btn-light btn-sm"><i class="bi bi-pencil"></i> Edit {{ $kind }}</a>
    <a href="{{ route('invoices.create', ['from' => $doc->id]) }}" class="btn btn-light btn-sm"><i class="bi bi-copy"></i> Duplicate</a>
    <form method="POST" action="{{ route('invoices.destroy', $doc) }}" class="ms-auto"
          data-confirm="{{ $doc->typeLabel() }} {{ $doc->number }} will be deleted permanently.{{ $group->count() > 1 ? ' The other document of this deal is kept.' : '' }}"
          data-confirm-title="Delete this {{ $kind }}?">
        @csrf @method('DELETE')
        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
    </form>
</div>

<div class="row g-3">
    <div class="col-xl-8 order-2 order-xl-1">
        <div class="preview-wrap">
            <iframe id="preview-{{ $doc->id }}" class="preview-frame" title="Preview of {{ $doc->typeLabel() }} {{ $doc->number }}"
                    @if ($active) src="{{ route('invoices.preview', $doc) }}" @else data-src="{{ route('invoices.preview', $doc) }}" @endif></iframe>
        </div>
    </div>
    <div class="col-xl-4 order-1 order-xl-2">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <div class="text-muted small">{{ $doc->typeLabel() }} · {{ ucfirst($doc->template) }} layout</div>
                    @include('invoices._status', ['invoice' => $doc])
                </div>
                <div class="amount-hero mb-3">₹{{ Money::inr($doc->total) }}</div>
                <table class="table table-kv small mb-0">
                    <tr><td>Billed by</td><td>{{ $doc->profile->name }}</td></tr>
                    <tr><td>Client</td><td><a href="{{ route('clients.show', $doc->client) }}">{{ $doc->buyer['name'] ?? $doc->client->name }}</a></td></tr>
                    <tr><td>Date</td><td>{{ $doc->invoice_date->format('d M Y') }}</td></tr>
                    @if ($doc->due_date)
                        <tr><td>Due</td><td class="{{ $doc->isOverdue() ? 'text-danger fw-semibold' : '' }}">{{ $doc->due_date->format('d M Y') }}@if ($doc->isOverdue()) · {{ (int) $doc->due_date->diffInDays(today()) }} days late @endif</td></tr>
                    @endif
                    @if ($doc->po_number)<tr><td>PO number</td><td>{{ $doc->po_number }}</td></tr>@endif
                    <tr><td>Sub total</td><td class="tabular">₹{{ Money::inr($doc->subtotal) }}</td></tr>
                    @if ($doc->is_gst)
                        <tr><td>Place of supply</td><td>{{ $doc->place_of_supply }}</td></tr>
                        @if ($doc->tax_type === 'cgst_sgst')
                            <tr><td>CGST / SGST</td><td class="tabular">₹{{ Money::inr($doc->cgst_total) }} / ₹{{ Money::inr($doc->sgst_total) }}</td></tr>
                        @else
                            <tr><td>IGST</td><td class="tabular">₹{{ Money::inr($doc->igst_total) }}</td></tr>
                        @endif
                        @if ($doc->cess_total > 0)<tr><td>Cess</td><td class="tabular">₹{{ Money::inr($doc->cess_total) }}</td></tr>@endif
                    @endif
                    @if ($doc->round_off != 0)<tr><td>Round off</td><td class="tabular">₹{{ Money::inr($doc->round_off) }}</td></tr>@endif
                    @if ($doc->paid_at)<tr><td>Paid on</td><td>{{ $doc->paid_at->format('d M Y') }}</td></tr>@endif
                </table>
                @if ($doc->remarks)
                    <div class="alert alert-light border small mt-3 mb-0 text-pre-line"><i class="bi bi-sticky me-1"></i>{{ $doc->remarks }}</div>
                @endif
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Update status</div>
            <div class="card-body">
                <form method="POST" action="{{ route('invoices.status', $doc) }}" class="row g-2">
                    @csrf @method('PATCH')
                    <div class="col-6">
                        <label class="visually-hidden" for="status-{{ $doc->id }}">Status</label>
                        <select name="status" id="status-{{ $doc->id }}" class="form-select form-select-sm" data-toggle-target="#paid-{{ $doc->id }}" data-toggle-value="paid">
                            @foreach (Invoice::STATUSES as $k => $v)<option value="{{ $k }}" @selected($doc->status === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6" id="paid-{{ $doc->id }}" @if ($doc->status !== 'paid') hidden @endif>
                        <label class="visually-hidden" for="paid-at-{{ $doc->id }}">Paid on</label>
                        <input type="date" name="paid_at" id="paid-at-{{ $doc->id }}" value="{{ ($doc->paid_at ?? today())->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" class="form-control form-control-sm" title="Paid on">
                    </div>
                    <div class="col-12"><button class="btn btn-sm btn-dark w-100">Save status</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
