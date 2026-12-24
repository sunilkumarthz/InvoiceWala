@extends('layouts.app')
@section('title', 'Bill Time · '.$project->name)
@php use App\Support\Duration; use App\Support\Money; @endphp

@section('crumbs')
    <a href="{{ route('projects.show', $project) }}" class="text-decoration-none text-muted">{{ $project->name }}</a> / Bill time
@endsection

@section('content')
@php $hourly = $project->isHourly(); @endphp
<div class="row g-3">
    <div class="{{ $hourly ? 'col-lg-7 col-xl-8' : 'col-lg-5 col-xl-4' }}">
        <div class="card">
            <div class="card-header">{{ $hourly ? 'Billing Period' : 'Billing Options' }}</div>
            <div class="card-body">
                <form method="GET" action="{{ route('projects.invoice', $project) }}" id="options-form" @class(['row g-3' => $hourly])>
                    @unless ($hourly)
                    <div class="mb-3">
                        <label class="form-label" for="opt-profile">Business Profile</label>
                        <select name="profile_id" id="opt-profile" class="form-select form-select-sm" data-autosubmit>
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}" {{ $options['profile_id'] == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    @endunless
                    <div class="{{ $hourly ? 'col-sm-5' : 'mb-3' }}">
                        <label class="form-label" for="opt-cycle">Billing Cycle Starts On</label>
                        {{-- A new cycle day clears the dates, so the page opens on the cycle with the oldest unbilled time. --}}
                        <select name="cycle_day" id="opt-cycle" class="form-select form-select-sm"
                                data-autosubmit data-autosubmit-clear="from to">
                            @foreach (\App\Support\BillingCycle::dayOptions() as $day => $label)
                                <option value="{{ $day }}" {{ $options['cycle_day'] === $day ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if ($options['cycle_day'] !== ($project->billing_cycle_day ?: 1))
                            <div class="form-text">Only for this bill. Change the project to keep it.</div>
                        @endif
                        @if ($hourly)
                            <div class="mt-2 small"><span class="badge {{ $isWholeCycle ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">{{ $isWholeCycle ? 'Full cycle' : 'Custom dates' }}</span></div>
                        @endif
                    </div>
                    <div class="{{ $hourly ? 'col-sm-7' : 'mb-3' }}">
                        @unless ($hourly)
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="form-label mb-0">Billing Period</span>
                            @if ($isWholeCycle)
                                <span class="badge bg-success-subtle text-success">Full cycle</span>
                            @else
                                <span class="badge bg-warning-subtle text-warning-emphasis">Custom dates</span>
                            @endif
                        </div>
                        @endunless
                        <div class="btn-group btn-group-sm w-100 mb-2" role="group" aria-label="Billing cycle">
                            <a href="{{ $cycleLinks['previous'] }}" class="btn btn-outline-secondary" title="Previous cycle"><i class="bi bi-chevron-left"></i></a>
                            <a href="{{ $cycleLinks['current'] }}" class="btn btn-outline-secondary flex-grow-1">{{ $isWholeCycle ? $cycle->label() : 'Current cycle' }}</a>
                            <a href="{{ $cycleLinks['next'] }}" class="btn btn-outline-secondary" title="Next cycle"><i class="bi bi-chevron-right"></i></a>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1" for="opt-from">From</label>
                                <input type="date" name="from" id="opt-from" value="{{ $options['from'] }}" class="form-control form-control-sm" data-autosubmit>
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1" for="opt-to">To</label>
                                <input type="date" name="to" id="opt-to" value="{{ $options['to'] }}" class="form-control form-control-sm" data-autosubmit>
                            </div>
                        </div>
                        @unless ($hourly)
                            <div class="form-text">The middle button opens the current cycle. Pick any dates for a custom period.</div>
                        @endunless
                    </div>

                    @unless ($hourly)
                    <div class="mb-3">
                        <label class="form-label" for="opt-grouping">Grouping</label>
                        <select name="grouping" id="opt-grouping" class="form-select form-select-sm" data-autosubmit>
                            @foreach (\App\Support\TimeInvoice::GROUPING as $k => $lbl)
                                <option value="{{ $k }}" {{ $options['grouping'] === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="opt-rate">{{ $project->isFixedCost() ? 'Project Fee / Cost (₹)' : 'Retainer / Overtime Rate (₹)' }}</label>
                        <input type="number" step="0.01" min="0" name="rate" id="opt-rate" value="{{ $options['rate'] }}" class="form-control form-control-sm" data-autosubmit>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="opt-hsn">HSN / SAC</label>
                        <input type="text" name="hsn_sac" id="opt-hsn" value="{{ $options['hsn_sac'] }}" class="form-control form-control-sm" placeholder="e.g. 998314" data-autosubmit>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="is_gst" value="1" id="opt-gst" class="form-check-input" {{ $options['is_gst'] ? 'checked' : '' }} data-autosubmit>
                        <label class="form-check-label" for="opt-gst">Apply GST ({{ rtrim(rtrim(number_format($options['gst_rate'], 2), '0'), '.') }}%)</label>
                    </div>
                    @endunless
                </form>
            </div>
        </div>
    @unless ($hourly)
        </div>
        <div class="col-lg-7 col-xl-8">
    @endunless
        @if ($outsideRange > 0)
            <div @class(['alert alert-info d-flex justify-content-between align-items-center gap-2 py-2 small', 'mt-3' => $hourly])>
                <span><i class="bi bi-info-circle me-1"></i>{{ $outsideRange }} more unbilled time {{ str('entry')->plural($outsideRange) }} {{ $outsideRange === 1 ? 'is' : 'are' }} outside these dates.</span>
                @if ($cycleLinks['oldest'])
                    <a href="{{ $cycleLinks['oldest'] }}" class="btn btn-sm btn-outline-primary text-nowrap">Show oldest</a>
                @endif
            </div>
        @endif

        @if ($hourly)
            @include('projects._hourly-invoice')
        @else
        <div class="card mb-3" id="invoice-preview">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <span>Invoice Lines Preview</span>
                @if ($lines)
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-secondary-subtle text-secondary">{{ Duration::clock($seconds) }} hours tracked</span>
                        <span class="badge bg-primary-subtle text-primary" id="bill-quantity">{{ Duration::clock($seconds) }} h to bill</span>
                    </div>
                @endif
            </div>
            <div class="card-body p-0">
                @if (empty($lines))
                    <div class="p-4 text-center text-muted">No finished, unbilled time is available to bill in this date range.</div>
                @else
                    <div class="px-3 py-2 small text-muted border-bottom" id="bill-duration-help">
                        Enter hours and minutes as 1:30 or 1.30. Every 60 minutes adds an hour. Unchanged lines keep the tracked seconds.
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="bill-lines" data-gst-rate="{{ $options['is_gst'] ? $options['gst_rate'] : 0 }}">
                            <thead>
                                <tr class="small text-muted">
                                    <th>Description</th>
                                    <th class="text-end">Tracked <span class="text-nowrap">(h:mm)</span></th>
                                    <th class="text-end bill-hours-col">Hours to bill<br>(h:mm)</th>
                                    <th class="text-end">Rate</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($lines as $line)
                                    <tr>
                                        <td class="text-break">
                                            <div class="fw-medium">{{ $line['description'] }}</div>
                                            <div class="small text-muted">{{ $line['entries'] }} time {{ str('entry')->plural($line['entries']) }}</div>
                                        </td>
                                        <td class="text-end text-muted" data-label="Tracked (h:mm)">{{ Duration::clock($line['seconds']) }} h</td>
                                        <td class="text-end position-relative" data-label="Hours to bill (h:mm)">
                                            <label class="visually-hidden" for="hours-{{ $line['key'] }}">Hours to bill for {{ $line['description'] }}</label>
                                            @php $typed = old('durations.'.$line['key']); @endphp
                                            <input type="text" inputmode="decimal" maxlength="8" required form="create-invoice-form"
                                                   name="durations[{{ $line['key'] }}]" id="hours-{{ $line['key'] }}"
                                                   aria-describedby="bill-duration-help" data-seconds="{{ $line['seconds'] }}"
                                                   value="{{ is_string($typed) ? $typed : Duration::clock($line['seconds']) }}"
                                                   data-line-hours data-rate="{{ $line['rate'] }}" data-amount="amount-{{ $line['key'] }}"
                                                   class="form-control form-control-sm text-end tabular @error('durations.'.$line['key']) is-invalid @enderror">
                                        </td>
                                        <td class="text-end" data-label="Rate">₹{{ Money::inr($line['rate']) }}</td>
                                        <td class="text-end fw-semibold" data-label="Amount" id="amount-{{ $line['key'] }}">₹{{ Money::inr(round($line['qty'] * $line['rate'], 2)) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="2" class="text-end">Hours to bill</td>
                                    <td class="text-end" id="bill-hours">{{ Duration::clock($seconds) }} h</td>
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
                    <span class="small text-muted">{{ count($entries) }} time {{ str('entry')->plural(count($entries)) }} will be marked as billed. Editing hours changes the charge only.</span>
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
        @endif
    </div>
    @if ($logs?->isNotEmpty())
        <aside class="col-lg-5 col-xl-4">
            @include('projects._time-logs')
        </aside>
    @endif
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/bill-time.js') }}?v={{ @filemtime(public_path('js/bill-time.js')) }}"></script>
@endpush
