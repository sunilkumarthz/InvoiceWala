@if ($invoice->isOverdue())
    <span class="badge badge-status status-overdue">Overdue</span>
@else
    <span class="badge badge-status status-{{ $invoice->status }}">{{ \App\Models\Invoice::STATUSES[$invoice->status] ?? $invoice->status }}</span>
@endif
