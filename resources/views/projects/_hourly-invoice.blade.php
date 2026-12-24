@php
    use App\Support\Duration;
    use App\Support\Money;
    $line = $lines[0] ?? null;
    $field = static fn ($name, $default) => is_scalar(old($name)) ? old($name) : $default;
@endphp
<div class="card mt-3" id="invoice-preview">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span>Invoice Summary</span>
        @if ($line)
            <span class="badge bg-primary-subtle text-primary" id="bill-quantity">{{ Duration::clock($seconds) }} h to bill</span>
        @endif
    </div>
    @if (! $line)
        <div class="card-body text-muted">
            @if ($availableCount)
                Select unbilled logs to start a draft.
            @else
                No finished, unbilled time is available to bill in this date range.
            @endif
        </div>
    @else
        <form method="POST" action="{{ route('projects.invoice.store', $project) }}" id="create-invoice-form">
            @csrf
            <input type="hidden" name="from" value="{{ $options['from'] }}">
            <input type="hidden" name="to" value="{{ $options['to'] }}">
            <input type="hidden" name="grouping" value="project">
            <input type="hidden" id="bill-entry-ids" name="entry_ids" value="{{ $entries->implode('id', ',') }}">
            <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
            <div class="card-body" id="bill-lines">
                <div class="row g-3">
                    <div class="col-sm-7">
                        <label class="form-label" for="opt-profile">Business Profile</label>
                        <select name="profile_id" id="opt-profile" class="form-select form-select-sm" required>
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}" @selected($field('profile_id', $options['profile_id']) == $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="opt-date">Invoice Date</label>
                        <input type="date" name="invoice_date" id="opt-date" value="{{ $field('invoice_date', $options['invoice_date']) }}"
                               required min="2000-01-01" max="2099-12-31" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="opt-description">Description</label>
                        <textarea name="description" id="opt-description" rows="2" required maxlength="1990"
                                  data-project="{{ $project->name }}" data-default="{{ $line['description'] }}"
                                  class="form-control form-control-sm">{{ $field('description', $line['description']) }}</textarea>
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="form-label" for="hours-{{ $line['key'] }}">Hours to bill (h:mm)</label>
                        <input type="text" inputmode="decimal" maxlength="8" required name="durations[{{ $line['key'] }}]"
                               id="hours-{{ $line['key'] }}" aria-describedby="bill-duration-help" data-line-hours data-seconds="{{ $seconds }}"
                               value="{{ old('fingerprint') === $fingerprint && ! $selectionChanged ? $field('durations.'.$line['key'], Duration::clock($seconds)) : Duration::clock($seconds) }}"
                               class="form-control form-control-sm tabular @error('durations.'.$line['key']) is-invalid @enderror">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="form-label" for="opt-rate">Hourly Rate (₹)</label>
                        <input type="number" step="0.01" min="0" max="9999999999" required name="rate" id="opt-rate"
                               value="{{ $field('rate', $options['rate']) }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="opt-hsn">HSN / SAC</label>
                        <input type="text" name="hsn_sac" id="opt-hsn" maxlength="20" value="{{ $field('hsn_sac', $options['hsn_sac']) }}"
                               class="form-control form-control-sm" placeholder="e.g. 998314">
                    </div>
                </div>
                <div class="form-text mt-2" id="bill-duration-help">
                    Enter 1:30 or 1.30 for 90 minutes. Changing the selected logs resets hours to the tracked total.
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3 border-top pt-3 mt-3">
                    <div class="form-check mb-0">
                        <input type="checkbox" name="is_gst" value="1" id="opt-gst" class="form-check-input"
                               @checked(old('fingerprint') ? old('is_gst') : $options['is_gst'])>
                        <label class="form-check-label" for="opt-gst">Apply GST</label>
                    </div>
                    <div class="col-5 col-sm-3">
                        <label class="visually-hidden" for="opt-gst-rate">GST rate (%)</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.01" min="0" max="100" name="gst_rate" id="opt-gst-rate"
                                   value="{{ $field('gst_rate', $options['gst_rate']) }}" class="form-control">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 small text-muted tabular">
                    <span>Subtotal <strong id="bill-subtotal">₹{{ Money::inr($totals['subtotal']) }}</strong></span>
                    <span>GST <strong id="bill-tax">₹{{ Money::inr($totals['tax_total']) }}</strong></span>
                </div>
                <div class="d-flex flex-wrap justify-content-between gap-2 mt-2 fw-semibold tabular">
                    <span>Total · <span id="bill-hours">{{ Duration::clock($seconds) }} h</span></span>
                    <span class="text-success" id="bill-total" aria-live="polite">₹{{ Money::inr($totals['total']) }}</span>
                </div>
            </div>
            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-muted">Only selected logs will be marked as billed.</span>
                <button type="submit" class="btn btn-primary"><i class="bi bi-file-earmark-plus me-1"></i> Create Draft Invoice</button>
            </div>
        </form>
    @endif
</div>
