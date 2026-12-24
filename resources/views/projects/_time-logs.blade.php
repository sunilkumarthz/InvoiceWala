@php
    use App\Support\Duration;
    $selected = array_fill_keys($entries->modelKeys(), true);
    $billed = $logs->whereNotNull('invoice_id');
    $now = now();
    $loggedSeconds = $logs->sum(fn ($log) => $log->elapsedSeconds($now));
@endphp

<fieldset class="card mb-3" id="bill-logs" aria-labelledby="log-heading" @disabled($availableCount)>
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span id="log-heading">Time Tracker Logs</span>
        <span class="small text-muted fw-normal">{{ Duration::clock($loggedSeconds) }} h total · {{ $availableCount }} unbilled · {{ $billed->count() }} billed ({{ Duration::clock($billed->sum('duration_seconds')) }} h)</span>
    </div>
    @if ($selectionChanged)
        <div class="px-3 py-2 small bg-warning-subtle">Some requested logs are unavailable. Review the selection before billing.</div>
    @endif
    @if ($billed->isNotEmpty())
        <details class="px-3 py-2 border-bottom small">
            <summary class="fw-medium">First and last logs by invoice in this period</summary>
            @foreach ($billed->groupBy('invoice_id') as $invoiceLogs)
                @php $first = $invoiceLogs->first(); @endphp
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                    <a class="text-break" href="{{ route('invoices.show', $first->invoice_id) }}">{{ $first->invoice?->number }}</a>
                    <span>{{ $first->started_at->format('d M Y H:i') }} – {{ $invoiceLogs->max('ended_at')?->format('d M Y H:i') }}</span>
                    <span class="text-muted">{{ $invoiceLogs->count() }} {{ str('log')->plural($invoiceLogs->count()) }} · {{ Duration::clock($invoiceLogs->sum('duration_seconds')) }} h</span>
                </div>
            @endforeach
        </details>
    @endif
    @if ($availableCount)
        <noscript>Enable JavaScript to change the selected logs.</noscript>
        <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom">
            <div class="btn-group" role="group" aria-label="Select unbilled logs">
                <button type="button" class="btn btn-sm btn-outline-secondary px-2" id="logs-all">Select all</button>
                <button type="button" class="btn btn-sm btn-outline-secondary px-2" id="logs-none">Clear</button>
                <button type="button" class="btn btn-sm btn-outline-secondary px-2" id="logs-range" aria-pressed="false">Select range</button>
            </div>
            <span class="small text-muted" id="logs-help" role="status">Only finished, unbilled logs can be selected.</span>
        </div>
    @endif
    <div class="bill-log-list">
        @foreach ($logs as $log)
            <div class="bill-log d-flex align-items-center gap-2 px-3 py-2">
                @if ($log->canBeBilled())
                    <input type="checkbox" class="form-check-input flex-shrink-0 mt-0" id="bill-log-{{ $log->id }}"
                           data-bill-entry value="{{ $log->id }}" data-seconds="{{ $log->duration_seconds }}"
                           data-date="{{ $log->started_at->format('d M Y') }}"
                           @checked(isset($selected[$log->id]))>
                @else
                    <i class="bi bi-lock text-muted" aria-hidden="true"></i>
                @endif
                <label class="bill-log-detail flex-grow-1 min-w-0" @if ($log->canBeBilled()) for="bill-log-{{ $log->id }}" @endif>
                    <span class="d-block small fw-medium text-break">{{ $log->task }}</span>
                    <span class="d-block small text-muted tabular">
                        <span class="text-nowrap">{{ $log->started_at->format('d M Y') }} · {{ $log->started_at->format('H:i') }}</span>
                        – {{ $log->ended_at?->format($log->started_at->isSameDay($log->ended_at) ? 'H:i' : 'd M Y H:i') ?? 'running' }}
                    </span>
                </label>
                <div class="text-end small">
                    <strong class="text-nowrap tabular">{{ Duration::clock($log->elapsedSeconds($now)) }} h</strong>
                    @if ($log->invoice)
                        <a class="d-block text-break" href="{{ route('invoices.show', $log->invoice) }}">Billed · {{ $log->invoice->number }}</a>
                    @else
                        <span class="d-block text-muted">{{ $log->isRunning() ? 'Running' : ($log->billable ? 'Unbilled' : 'Non-billable') }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    @if ($availableCount)
        <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="small fw-medium" id="logs-total" aria-live="polite">{{ count($entries) }} of {{ $availableCount }} selected · {{ Duration::clock($seconds) }} h</span>
            @unless ($lines)
                <input type="hidden" id="bill-entry-ids" name="entry_ids" form="options-form" value="">
                <button type="submit" form="options-form" class="btn btn-primary btn-sm" id="logs-apply" disabled>Use selected logs</button>
            @endunless
        </div>
    @endif
</fieldset>
