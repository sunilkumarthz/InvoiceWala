{{-- Time entry status badge. showRunning: the dashboard tracker marks a running timer. --}}
@if (($showRunning ?? false) && $entry->isRunning())
    <span class="badge bg-success-subtle text-success">Running</span>
@elseif ($entry->isLocked())
    <span class="badge bg-secondary-subtle text-secondary" title="On invoice {{ $entry->invoice?->number }}">Invoiced</span>
@elseif ($entry->billable)
    <span class="badge bg-primary-subtle text-primary">Billable</span>
@else
    <span class="badge bg-light text-muted border">Non-billable</span>
@endif
