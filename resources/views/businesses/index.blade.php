@extends('layouts.app')
@section('title', 'My Businesses')

@section('actions')
    <a href="{{ route('businesses.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i><span class="hide-xs"> Add business</span></a>
@endsection

@section('content')
<p class="text-muted small mb-3">Each business is a “Billed by” profile with its own logo, signature, bank details and invoice numbering.</p>

<div class="row g-3">
    @forelse ($businesses as $b)
        <div class="col-md-6 col-xxl-4">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        @if ($b->logo_path)
                            <img src="{{ $b->logoUrl() }}" class="biz-logo" alt="{{ $b->name }} logo">
                        @else
                            <span class="biz-initial">{{ mb_strtoupper(mb_substr($b->name, 0, 1)) }}</span>
                        @endif
                        <div class="min-w-0">
                            <h2 class="h6 fw-semibold mb-0 text-truncate">{{ $b->name }}</h2>
                            <div class="small text-muted">{{ $b->state ?: 'State not set' }}
                                @if ($b->gstin)<span class="badge badge-soft ms-1">GST registered</span>@endif</div>
                        </div>
                    </div>
                    <table class="table table-kv small mb-0">
                        <tr><td>GSTIN</td><td class="font-monospace">{{ $b->gstin ?: 'Not registered' }}</td></tr>
                        <tr><td>PAN</td><td class="font-monospace">{{ $b->pan ?: '—' }}</td></tr>
                        <tr><td>Number format</td><td><code>{{ $b->number_format }}</code></td></tr>
                        <tr><td>Next number</td><td class="fw-semibold">{{ $b->suggestedNumber() }}</td></tr>
                        <tr><td>Default layout</td><td>{{ ucfirst($b->default_template) }}</td></tr>
                        <tr><td>Documents</td><td>{{ $b->invoices_count }}</td></tr>
                    </table>
                </div>
                <div class="card-footer d-flex gap-2 align-items-center">
                    <a href="{{ route('invoices.create', ['profile_id' => $b->id]) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-plus"></i> New invoice</a>
                    <a href="{{ route('businesses.edit', $b) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i> Edit</a>
                    @if ($b->invoices_count === 0)
                        <form method="POST" action="{{ route('businesses.destroy', $b) }}" class="ms-auto" data-confirm="{{ $b->name }} and its logo and signature will be deleted." data-confirm-title="Delete this business?">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-link text-danger" title="Delete" aria-label="Delete {{ $b->name }}"><i class="bi bi-trash"></i></button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="card">
                <div class="empty">
                    <div class="empty-icon"><i class="bi bi-building"></i></div>
                    <h3>Add your first business</h3>
                    <p class="small mb-3">Your business details print in the “Billed by” box on every invoice.</p>
                    <a href="{{ route('businesses.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Add business</a>
                </div>
            </div>
        </div>
    @endforelse
</div>
@endsection
