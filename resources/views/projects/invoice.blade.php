@extends('layouts.app')
@section('title', 'Bill Time · '.$project->name)
@php use App\Support\Duration; use App\Support\Money; @endphp

@section('crumbs')
    <a href="{{ route('projects.show', $project) }}" class="text-decoration-none text-muted">{{ $project->name }}</a> / Bill time
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Billing Options</div>
            <div class="card-body">
                <form method="GET" action="{{ route('projects.invoice', $project) }}" id="options-form">
                    <div class="mb-3">
                        <label class="form-label" for="opt-profile">Business Profile</label>
                        <select name="profile_id" id="opt-profile" class="form-select form-select-sm" onchange="this.form.submit()">
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}" {{ $options['profile_id'] == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="opt-cycle">Billing Cycle Starts On</label>
                        {{-- A new cycle day clears the dates, so the page opens on the cycle with the oldest unbilled time. --}}
                        <select name="cycle_day" id="opt-cycle" class="form-select form-select-sm"
                                onchange="this.form.from.value = ''; this.form.to.value = ''; this.form.submit()">
                            @foreach (\App\Support\BillingCycle::dayOptions() as $day => $label)
                                <option value="{{ $day }}" {{ $options['cycle_day'] === $day ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if ($options['cycle_day'] !== ($project->billing_cycle_day ?: 1))
                            <div class="form-text">Only for this bill. Change the project to keep it.</div>
                        @endif
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="form-label mb-0">Billing Period</span>
                            @if ($isWholeCycle)
                                <span class="badge bg-success-subtle text-success">Full cycle</span>
                            @else
                                <span class="badge bg-warning-subtle text-warning-emphasis">Custom dates</span>
                            @endif
                        </div>
                        <div class="btn-group btn-group-sm w-100 mb-2" role="group" aria-label="Billing cycle">
                            <a href="{{ $cycleLinks['previous'] }}" class="btn btn-outline-secondary" title="Previous cycle"><i class="bi bi-chevron-left"></i></a>
                            <a href="{{ $cycleLinks['current'] }}" class="btn btn-outline-secondary flex-grow-1">{{ $cycle->label() }}</a>
                            <a href="{{ $cycleLinks['next'] }}" class="btn btn-outline-secondary" title="Next cycle"><i class="bi bi-chevron-right"></i></a>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1" for="opt-from">From</label>
                                <input type="date" name="from" id="opt-from" value="{{ $options['from'] }}" class="form-control form-control-sm" onchange="this.form.submit()">
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1" for="opt-to">To</label>
                                <input type="date" name="to" id="opt-to" value="{{ $options['to'] }}" class="form-control form-control-sm" onchange="this.form.submit()">
                            </div>
                        </div>
                        <div class="form-text">The middle button opens the current cycle. Pick any dates for a custom period.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="opt-grouping">Grouping</label>
                        <select name="grouping" id="opt-grouping" class="form-select form-select-sm" onchange="this.form.submit()">
                            @foreach (\App\Support\TimeInvoice::GROUPING as $k => $lbl)
                                <option value="{{ $k }}" {{ $options['grouping'] === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="opt-rate">{{ $project->isFixedCost() ? 'Project Fee / Cost (₹)' : ($project->isMonthlyHours() ? 'Retainer / Overtime Rate (₹)' : 'Hourly Rate (₹)') }}</label>
                        <input type="number" step="0.01" min="0" name="rate" id="opt-rate" value="{{ $options['rate'] }}" class="form-control form-control-sm" onchange="this.form.submit()">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="opt-hsn">HSN / SAC</label>
                        <input type="text" name="hsn_sac" id="opt-hsn" value="{{ $options['hsn_sac'] }}" class="form-control form-control-sm" placeholder="e.g. 998314" onchange="this.form.submit()">
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="is_gst" value="1" id="opt-gst" class="form-check-input" {{ $options['is_gst'] ? 'checked' : '' }} onchange="this.form.submit()">
                        <label class="form-check-label" for="opt-gst">Apply GST ({{ rtrim(rtrim(number_format($options['gst_rate'], 2), '0'), '.') }}%)</label>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        @if ($outsideRange > 0)
            <div class="alert alert-info d-flex justify-content-between align-items-center gap-2 py-2 small">
                <span><i class="bi bi-info-circle me-1"></i>{{ $outsideRange }} more unbilled time {{ str('entry')->plural($outsideRange) }} {{ $outsideRange === 1 ? 'is' : 'are' }} outside these dates.</span>
                @if ($cycleLinks['oldest'])
                    <a href="{{ $cycleLinks['oldest'] }}" class="btn btn-sm btn-outline-primary text-nowrap">Show oldest</a>
                @endif
            </div>
        @endif

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Invoice Lines Preview</span>
                <span class="badge bg-secondary-subtle text-secondary">{{ Duration::clock($seconds) }} hours tracked</span>
            </div>
            <div class="card-body p-0">
                @if (empty($lines))
                    <div class="p-4 text-center text-muted">No unbilled time entries found in this date range. Time that is already on an invoice is not shown.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="bill-lines" data-gst-rate="{{ $options['is_gst'] ? $options['gst_rate'] : 0 }}">
                            <thead>
                                <tr class="small text-muted">
                                    <th>Description</th>
                                    <th class="text-end">Tracked</th>
                                    <th class="text-end" style="width: 8.5rem">Hours to bill</th>
                                    <th class="text-end">Rate</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($lines as $line)
                                    <tr>
                                        <td>
                                            <div class="fw-medium">{{ $line['description'] }}</div>
                                            <div class="small text-muted">{{ $line['entries'] }} time {{ str('entry')->plural($line['entries']) }}</div>
                                        </td>
                                        <td class="text-end text-nowrap text-muted">{{ $line['qty'] }} h</td>
                                        <td class="text-end">
                                            <label class="visually-hidden" for="hours-{{ $line['key'] }}">Hours to bill for {{ $line['description'] }}</label>
                                            <input type="number" step="0.01" min="0" max="99999" form="create-invoice-form"
                                                   name="hours[{{ $line['key'] }}]" id="hours-{{ $line['key'] }}"
                                                   value="{{ old('hours.'.$line['key'], $line['qty']) }}"
                                                   data-line-hours data-rate="{{ $line['rate'] }}" data-amount="amount-{{ $line['key'] }}"
                                                   class="form-control form-control-sm text-end @error('hours.'.$line['key']) is-invalid @enderror">
                                        </td>
                                        <td class="text-end text-nowrap">₹{{ Money::inr($line['rate']) }}</td>
                                        <td class="text-end fw-semibold text-nowrap" id="amount-{{ $line['key'] }}">₹{{ Money::inr(round($line['qty'] * $line['rate'], 2)) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="2" class="text-end">Hours to bill</td>
                                    <td class="text-end" id="bill-hours">{{ number_format(array_sum(array_column($lines, 'qty')), 2) }} h</td>
                                    <td class="text-end">Subtotal</td>
                                    <td class="text-end" id="bill-subtotal">₹{{ Money::inr($totals['subtotal'] ?? 0) }}</td>
                                </tr>
                                @if ($options['is_gst'])
                                    <tr>
                                        <td colspan="4" class="text-end">GST</td>
                                        <td class="text-end" id="bill-tax">₹{{ Money::inr($totals['tax_total'] ?? 0) }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td colspan="4" class="text-end">Total</td>
                                    <td class="text-end text-success fs-6" id="bill-total">₹{{ Money::inr($totals['total'] ?? 0) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
            @if (!empty($lines))
                <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="small text-muted">{{ count($entries) }} time {{ str('entry')->plural(count($entries)) }} will be marked as billed and will not show on the next bill. Change the hours above to round them off.</span>
                    <form method="POST" action="{{ route('projects.invoice.store', $project) }}" id="create-invoice-form">
                        @csrf
                        @foreach ($options as $k => $v)
                            <input type="hidden" name="{{ $k }}" value="{{ is_bool($v) ? (int) $v : $v }}">
                        @endforeach
                        <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-file-earmark-plus me-1"></i> Create Draft Invoice</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Recalculates line amounts and totals as hours are typed. The server repeats the same sums when saving.
    (function () {
        const inputs = document.querySelectorAll('[data-line-hours]');
        const table = document.getElementById('bill-lines');
        if (!inputs.length || !table) {
            return;
        }
        const gstRate = parseFloat(table.dataset.gstRate) || 0;
        const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
        const money = (n) => '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const setText = (id, text) => { const el = document.getElementById(id); if (el) { el.textContent = text; } };

        function recalculate() {
            let hours = 0, subtotal = 0, tax = 0;
            inputs.forEach((input) => {
                const qty = round2(Math.max(0, parseFloat(input.value) || 0));
                const amount = round2(qty * (parseFloat(input.dataset.rate) || 0));
                hours += qty;
                subtotal += amount;
                tax += round2(amount * gstRate / 100);
                setText(input.dataset.amount, money(amount));
            });
            setText('bill-hours', round2(hours).toFixed(2) + ' h');
            setText('bill-subtotal', money(round2(subtotal)));
            setText('bill-tax', money(round2(tax)));
            setText('bill-total', money(round2(subtotal + tax)));
        }

        inputs.forEach((input) => input.addEventListener('input', recalculate));
    })();
</script>
@endpush
