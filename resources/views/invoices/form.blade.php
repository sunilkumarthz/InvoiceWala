@extends('layouts.app')
@php
    use App\Models\Invoice;
    $editing = $invoice->exists;
    $isGst = (bool) old('is_gst', $invoice->is_gst);
    $isPaid = old('status', $invoice->status) === 'paid';
    $profileData = $profiles->mapWithKeys(fn ($p) => [$p->id => [
        'state' => $p->state, 'template' => $p->default_template, 'notes' => $p->default_notes,
        'terms' => $p->default_terms, 'bank' => $p->bank_details, 'gstin' => $p->gstin,
        'signature' => (bool) $p->signature_path,
    ]]);
    $clientData = $clients->mapWithKeys(fn ($c) => [$c->id => ['state' => $c->state, 'address' => $c->address, 'gstin' => $c->gstin, 'phone' => $c->phone]]);
@endphp
@section('title', $editing ? 'Edit '.$invoice->typeLabel().' '.$invoice->number : 'New invoice')
@section('crumbs')<a href="{{ route('invoices.index') }}">Invoices</a>@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('invoices.update', $invoice) : route('invoices.store') }}" id="invoiceForm" autocomplete="off" data-dirty-guard>
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-xl-8">
            {{-- Invoice details --}}
            <div class="card mb-3">
                <div class="card-header bg-white"><strong>Invoice details</strong></div>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Billed by (Business) *</label>
                        <select name="profile_id" id="profile_id" class="form-select" required>
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}" @selected(old('profile_id', $invoice->profile_id) == $p->id)>{{ $p->name }}{{ $p->gstin ? ' (GST)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Document type *</label>
                        <select name="type" id="type" class="form-select">
                            @foreach (Invoice::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $invoice->type) === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Layout *</label>
                        <select name="template" id="template" class="form-select">
                            @foreach (Invoice::TEMPLATES as $k => $v)<option value="{{ $k }}" @selected(old('template', $invoice->template) === $k)>{{ ucfirst($k) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Heading printed on PDF *</label>
                        <input name="title" id="title" value="{{ old('title', $invoice->title) }}" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Invoice number *</label>
                        <div class="input-group">
                            <input name="number" id="number" value="{{ old('number', $invoice->number) }}" class="form-control" required>
                            <button type="button" class="btn btn-outline-secondary" id="suggestNumber" title="Use next auto number"><i class="bi bi-arrow-repeat"></i></button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">PO number</label>
                        <input name="po_number" value="{{ old('po_number', $invoice->po_number) }}" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Invoice date *</label>
                        <input type="date" name="invoice_date" id="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d')) }}" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="due_date">Due date</label>
                        <div class="input-group">
                            <input type="date" name="due_date" id="due_date" value="{{ old('due_date', $invoice->due_date?->format('Y-m-d')) }}" class="form-control">
                            <button type="button" class="btn btn-outline-secondary" id="dueDefault" title="1 week after the invoice date (Monday if that is a weekend)">+1W</button>
                        </div>
                        <div class="form-text" id="dueHint"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="status" class="form-select">
                            @foreach (Invoice::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $invoice->status) === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3" id="paidWrap" @if (! $isPaid) hidden @endif>
                        <label class="form-label">Paid on</label>
                        <input type="date" name="paid_at" value="{{ old('paid_at', $invoice->paid_at?->format('Y-m-d')) }}" class="form-control">
                    </div>
                </div>
            </div>

            {{-- Items --}}
            <div class="card mb-3">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Items</strong>
                    <span class="small text-muted" id="taxModeHint"></span>
                </div>
                <div class="table-responsive">
                    <table class="table items-table mb-0" id="itemsTable">
                        <thead>
                        <tr>
                            <th>Description *</th>
                            <th class="gst-col item-hsn">HSN/SAC</th>
                            <th class="item-qty">Qty</th>
                            <th class="item-rate">Rate (₹)</th>
                            <th class="gst-col item-gst">GST %</th>
                            <th class="cess-col item-cess">Cess %</th>
                            <th class="text-end item-amount">Amount</th>
                            <th class="item-remove"></th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="card-body pt-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addRow"><i class="bi bi-plus-lg"></i> Add item</button>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none" id="addCess" hidden><i class="bi bi-plus-lg"></i> Add cess</button>
                </div>
            </div>

            {{-- Notes etc --}}
            <div class="card mb-3">
                <div class="card-header bg-white"><strong>Payment details, notes &amp; terms</strong></div>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Bank &amp; payment details</label>
                        <textarea name="bank_details" id="bank_details" rows="6" class="form-control">{{ old('bank_details', $invoice->bank_details) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" id="notes" rows="2" class="form-control">{{ old('notes', $invoice->notes) }}</textarea>
                        <label class="form-label mt-2">Terms &amp; conditions</label>
                        <textarea name="terms" id="terms" rows="2" class="form-control">{{ old('terms', $invoice->terms) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Internal remarks <span class="text-muted small">(only for you, never printed)</span></label>
                        <textarea name="remarks" rows="2" class="form-control">{{ old('remarks', $invoice->remarks) }}</textarea>
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="show_signature" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="show_signature" value="1" id="show_signature" @checked(old('show_signature', $invoice->show_signature ?? true))>
                            <label class="form-check-label" for="show_signature">Print signature (if uploaded in business profile)</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            {{-- Bill to --}}
            <div class="card mb-3">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Billed to</strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#clientModal"><i class="bi bi-person-plus"></i> New client</button>
                </div>
                <div class="card-body">
                    <select name="client_id" id="client_id" class="form-select" required>
                        <option value="">— Select client —</option>
                        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected(old('client_id', $invoice->client_id) == $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                    <div id="clientInfo" class="small text-muted mt-2 text-pre-line"></div>
                </div>
            </div>

            {{-- GST --}}
            <div class="card mb-3">
                <div class="card-header bg-white"><strong>GST</strong></div>
                <div class="card-body">
                    <input type="hidden" name="is_gst" value="0">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" name="is_gst" value="1" id="is_gst" @checked($isGst)>
                        <label class="form-check-label" for="is_gst">This is a GST invoice</label>
                    </div>
                    <div id="gstFields" @if (! $isGst) hidden @endif>
                        <label class="form-label small">Place of supply</label>
                        <select name="place_of_supply" id="place_of_supply" class="form-select form-select-sm">
                            <option value="">— Same as client state —</option>
                            @foreach ($states as $s)<option value="{{ $s }}" @selected(old('place_of_supply', $invoice->place_of_supply) === $s)>{{ $s }}</option>@endforeach
                        </select>
                        <div class="form-text">Same state as your business = CGST + SGST. Different state = IGST.</div>
                    </div>
                </div>
            </div>

            {{-- Totals --}}
            <div class="card mb-3 position-sticky totals-card">
                <div class="card-body">
                    <table class="table table-sm mb-2">
                        <tr><td>Sub total</td><td class="text-end" id="tSub">0.00</td></tr>
                        <tr class="t-cgst"><td>CGST</td><td class="text-end" id="tCgst">0.00</td></tr>
                        <tr class="t-sgst"><td>SGST</td><td class="text-end" id="tSgst">0.00</td></tr>
                        <tr class="t-igst"><td>IGST</td><td class="text-end" id="tIgst">0.00</td></tr>
                        <tr class="t-cess"><td>Cess</td><td class="text-end" id="tCess">0.00</td></tr>
                        <tr class="t-round"><td>Round off</td><td class="text-end" id="tRound">0.00</td></tr>
                        <tr class="fs-5 fw-bold grand"><td>Total</td><td class="text-end" id="tTotal">₹0.00</td></tr>
                    </table>
                    <input type="hidden" name="round_off_enabled" value="0">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="round_off_enabled" value="1" id="round_off" @checked(old('round_off_enabled', ($invoice->round_off ?? 0) != 0))>
                        <label class="form-check-label small" for="round_off">Round off total to nearest rupee</label>
                    </div>
                    <button class="btn btn-primary w-100 py-2"><i class="bi bi-check2-circle"></i> {{ $editing ? 'Update' : 'Save' }} invoice</button>
                    <a href="{{ $editing ? route('invoices.show', $invoice) : route('invoices.index') }}" class="btn btn-light w-100 mt-2">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>

{{-- Quick add client --}}
<div class="modal fade" id="clientModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="clientForm">
            <div class="modal-header"><h5 class="modal-title">New client</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small">Name *</label><input name="name" class="form-control" required></div>
                <div class="col-12"><label class="form-label small">Address</label><textarea name="address" rows="3" class="form-control"></textarea></div>
                <div class="col-6"><label class="form-label small">State</label>
                    <select name="state" class="form-select"><option value="">—</option>@foreach ($states as $s)<option>{{ $s }}</option>@endforeach</select></div>
                <div class="col-6"><label class="form-label small">GSTIN</label><input name="gstin" maxlength="15" class="form-control text-uppercase"></div>
                <div class="col-6"><label class="form-label small">Phone</label><input name="phone" class="form-control"></div>
                <div class="col-6"><label class="form-label small">Email</label><input type="email" name="email" class="form-control"></div>
                <div class="col-12 text-danger small" id="clientErrors"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save client</button></div>
        </form>
    </div>
</div>

<template id="rowTpl">
    <tr>
        <td><textarea name="items[__i__][description]" rows="2" class="form-control form-control-sm" required></textarea></td>
        <td class="gst-col"><input name="items[__i__][hsn_sac]" class="form-control form-control-sm"></td>
        <td><input name="items[__i__][qty]" type="number" step="any" min="0" value="1" class="form-control form-control-sm num calc"></td>
        <td><input name="items[__i__][rate]" type="number" step="any" value="0" class="form-control form-control-sm num calc"></td>
        <td class="gst-col"><input name="items[__i__][gst_rate]" type="number" step="any" min="0" max="100" value="0" list="gstRates" class="form-control form-control-sm num calc"></td>
        <td class="cess-col"><input name="items[__i__][cess_rate]" type="number" step="any" min="0" max="100" value="0" class="form-control form-control-sm num calc"></td>
        <td class="text-end pt-3 amount">0.00</td>
        <td><button type="button" class="btn btn-sm btn-link text-danger remove" title="Remove"><i class="bi bi-trash"></i></button></td>
    </tr>
</template>
<datalist id="gstRates"><option value="0"><option value="5"><option value="12"><option value="18"><option value="28"></datalist>
@endsection

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
    const profiles = @json($profileData);
    const clients = @json($clientData);
    const titles = @json(Invoice::TITLES);
    const editing = @json($editing);
    const initialItems = @json(array_values($items));
    const $ = (s, el = document) => el.querySelector(s);
    const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
    const tbody = $('#itemsTable tbody');
    let idx = 0, numberTouched = editing;
    // Cess % column: shown when an item already has cess, or after "Add cess". Stays until the page reloads.
    let cessShown = initialItems.some(item => parseFloat(item.cess_rate) > 0);

    function addRow(data = {}) {
        const html = $('#rowTpl').innerHTML.replaceAll('__i__', idx++);
        tbody.insertAdjacentHTML('beforeend', html);
        const tr = tbody.lastElementChild;
        ['description', 'hsn_sac', 'qty', 'rate', 'gst_rate', 'cess_rate'].forEach(f => {
            if (data[f] !== undefined && data[f] !== null) tr.querySelector(`[name$="[${f}]"]`).value = data[f];
        });
        recalc();
    }

    const fmt = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const r2 = n => Math.round((n + Number.EPSILON) * 100) / 100;

    function taxMode() {
        if (!$('#is_gst').checked) return 'none';
        const p = profiles[$('#profile_id').value] || {};
        const c = clients[$('#client_id').value] || {};
        const place = $('#place_of_supply').value || c.state || '';
        return p.state && place && p.state.toLowerCase() === place.toLowerCase() ? 'cgst_sgst' : 'igst';
    }

    function recalc() {
        const gst = $('#is_gst').checked, mode = taxMode();
        let sub = 0, cg = 0, sg = 0, ig = 0, cs = 0;
        $$('tr', tbody).forEach(tr => {
            const v = f => parseFloat(tr.querySelector(`[name$="[${f}]"]`).value) || 0;
            const amt = r2(v('qty') * v('rate'));
            const tax = gst ? r2(amt * v('gst_rate') / 100) : 0;
            const cess = gst ? r2(amt * v('cess_rate') / 100) : 0;
            if (mode === 'cgst_sgst') { const h = r2(tax / 2); cg += h; sg += r2(tax - h); } else if (mode === 'igst') { ig += tax; }
            cs += cess; sub += amt;
            tr.querySelector('.amount').textContent = fmt(amt);
        });
        let gross = r2(sub + cg + sg + ig + cs);
        const round = $('#round_off').checked ? r2(Math.round(gross) - gross) : 0;
        $('#tSub').textContent = fmt(sub); $('#tCgst').textContent = fmt(cg); $('#tSgst').textContent = fmt(sg);
        $('#tIgst').textContent = fmt(ig); $('#tCess').textContent = fmt(cs); $('#tRound').textContent = fmt(round);
        $('#tTotal').textContent = '₹' + fmt(gross + round);
        $$('.t-cgst,.t-sgst').forEach(e => e.hidden = mode !== 'cgst_sgst');
        $('.t-igst').hidden = mode !== 'igst';
        $('.t-cess').hidden = !(gst && cs > 0);
        $('.t-round').hidden = round === 0;
        $$('.gst-col').forEach(e => e.hidden = !gst);
        $$('.cess-col').forEach(e => e.hidden = !(gst && cessShown));
        $('#addCess').hidden = !gst || cessShown;
        $('#gstFields').hidden = !gst;
        $('#taxModeHint').textContent = mode === 'cgst_sgst' ? 'Intra-state supply: CGST + SGST' : (mode === 'igst' ? 'Inter-state supply: IGST' : 'Without GST');
    }

    function showClient() {
        const c = clients[$('#client_id').value];
        const showState = c && c.state && !(c.address || '').includes(c.state);
        $('#clientInfo').textContent = c ? [c.address, showState ? c.state : '', c.gstin ? 'GSTIN ' + c.gstin : '', c.phone ? 'Ph: ' + c.phone : ''].filter(Boolean).join('\n') : '';
    }

    async function suggestNumber() {
        const url = @json(route('invoices.next-number')) + '?profile_id=' + $('#profile_id').value + '&date=' + $('#invoice_date').value;
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        if (res.ok) $('#number').value = (await res.json()).number;
    }

    // events
    tbody.addEventListener('input', e => { if (e.target.classList.contains('calc')) recalc(); });
    tbody.addEventListener('click', e => {
        const btn = e.target.closest('.remove');
        if (btn) { if ($$('tr', tbody).length > 1) btn.closest('tr').remove(); recalc(); }
    });
    $('#addRow').addEventListener('click', () => addRow());
    $('#addCess').addEventListener('click', () => {
        cessShown = true;
        recalc();
        // The button hides itself: move focus to the new column so keyboard users carry on there.
        const firstCess = tbody.querySelector('[name$="[cess_rate]"]');
        (firstCess || $('#addRow')).focus();
    });
    ['#is_gst', '#place_of_supply', '#round_off', '#client_id'].forEach(s => $(s).addEventListener('change', recalc));
    $('#client_id').addEventListener('change', showClient);
    $('#number').addEventListener('input', () => numberTouched = true);
    $('#suggestNumber').addEventListener('click', suggestNumber);
    $('#invoice_date').addEventListener('change', () => { if (!numberTouched) suggestNumber(); });

    // Due date: 1 week after the invoice date; a Saturday or Sunday moves to Monday (same rule as App\Support\DueDate).
    const parseDate = v => { const [y, m, d] = (v || '').split('-').map(Number); return y ? new Date(y, m - 1, d) : null; };
    const isoDate = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    function defaultDue() {
        const d = parseDate($('#invoice_date').value);
        if (!d) return '';
        d.setDate(d.getDate() + {{ \App\Support\DueDate::DAYS }});
        if (d.getDay() === 6) d.setDate(d.getDate() + 2);
        if (d.getDay() === 0) d.setDate(d.getDate() + 1);
        return isoDate(d);
    }
    function dueHint() {
        const due = parseDate($('#due_date').value), inv = parseDate($('#invoice_date').value);
        if (!due) { $('#dueHint').textContent = 'No due date'; return; }
        const days = inv ? Math.round((due - inv) / 86400000) : null;
        const weekend = due.getDay() === 0 || due.getDay() === 6;
        $('#dueHint').textContent = due.toLocaleDateString('en-IN', { weekday: 'long' }) + (days !== null ? ' · ' + days + ' days after invoice date' : '') + (weekend ? ' · falls on a weekend' : '');
        $('#dueHint').classList.toggle('text-danger', weekend || (days !== null && days < 0));
    }
    // On a saved invoice, keep a due date that was set by hand (or left empty); otherwise follow the invoice date.
    let dueTouched = editing && $('#due_date').value !== defaultDue();
    $('#due_date').addEventListener('input', () => { dueTouched = true; dueHint(); });
    $('#due_date').addEventListener('change', dueHint);
    $('#dueDefault').addEventListener('click', () => { $('#due_date').value = defaultDue(); dueTouched = false; dueHint(); });
    $('#invoice_date').addEventListener('change', () => { if (!dueTouched) $('#due_date').value = defaultDue(); dueHint(); });
    dueHint();
    $('#type').addEventListener('change', e => {
        if (Object.values(titles).includes($('#title').value.toUpperCase()) || !$('#title').value) $('#title').value = titles[e.target.value];
        if (e.target.value === 'tax_invoice') { $('#is_gst').checked = true; $('#template').value = 'classic'; }
        recalc();
    });
    $('#profile_id').addEventListener('change', e => {
        const p = profiles[e.target.value] || {};
        if (!editing) {
            $('#template').value = p.template || 'modern';
            $('#notes').value = p.notes || '';
            $('#terms').value = p.terms || '';
            $('#bank_details').value = p.bank || '';
            if (!numberTouched) suggestNumber();
        }
        recalc();
    });
    const syncPaid = () => { $('#paidWrap').hidden = $('#status').value !== 'paid'; };
    $('#status').addEventListener('change', syncPaid);
    syncPaid();

    // quick-add client
    $('#clientForm').addEventListener('submit', async e => {
        e.preventDefault();
        const res = await fetch(@json(route('clients.store')), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: new FormData(e.target),
        });
        const data = await res.json();
        if (!res.ok) { $('#clientErrors').textContent = Object.values(data.errors || {}).flat().join(' '); return; }
        clients[data.id] = { state: data.state, address: data.address, gstin: data.gstin, phone: data.phone };
        $('#client_id').add(new Option(data.name, data.id, true, true));
        showClient(); recalc();
        bootstrap.Modal.getInstance($('#clientModal')).hide();
        e.target.reset(); $('#clientErrors').textContent = '';
    });

    (initialItems.length ? initialItems : [{}]).forEach(addRow);
    showClient(); recalc();
})();
</script>
@endpush
