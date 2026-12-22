@extends('layouts.app')
@section('title', 'Clients')
@php use App\Support\Money; @endphp

@section('actions')
    <a href="{{ route('clients.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i><span class="hide-xs"> New client</span></a>
@endsection

@section('content')
<form class="d-flex gap-2 mb-3 client-search" method="GET" role="search">
    <label class="visually-hidden" for="client-q">Search clients</label>
    <input id="client-q" type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search by name, GSTIN, email or phone">
    <button class="btn btn-sm btn-dark px-3"><i class="bi bi-search"></i></button>
    @if (request('q'))<a href="{{ route('clients.index') }}" class="btn btn-sm btn-light" title="Clear search"><i class="bi bi-x-lg"></i></a>@endif
</form>

<div class="card">
    @if ($clients->isEmpty())
        <div class="empty">
            <div class="empty-icon"><i class="bi bi-people"></i></div>
            @if (request('q'))
                <h3>No clients match “{{ request('q') }}”</h3>
                <a href="{{ route('clients.index') }}" class="btn btn-light btn-sm mt-2">Clear search</a>
            @else
                <h3>No clients yet</h3>
                <p class="small mb-3">Add the people and companies you bill.</p>
                <a href="{{ route('clients.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New client</a>
            @endif
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Name</th><th class="d-none d-xl-table-cell">State</th><th class="d-none d-xl-table-cell">GSTIN</th><th class="d-none d-md-table-cell">Contact</th><th class="text-center hide-xs">Invoices</th><th class="text-end hide-xs">Billed</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($clients as $client)
                    <tr data-href="{{ route('clients.show', $client) }}">
                        <td>
                            <a href="{{ route('clients.show', $client) }}" class="row-link">{{ $client->name }}</a>
                            {{-- Phones: invoice count and billed move under the name, so the row actions fit beside it. --}}
                            <div class="cell-sub d-sm-none">{{ $client->invoices_count }} {{ \Illuminate\Support\Str::plural('invoice', $client->invoices_count) }} · <span class="tabular">₹{{ Money::inr($client->billed ?? 0) }}</span></div>
                        </td>
                        <td class="d-none d-xl-table-cell">{{ $client->state ?: '—' }}</td>
                        <td class="small d-none d-xl-table-cell font-monospace">{{ $client->gstin ?: '—' }}</td>
                        <td class="small d-none d-md-table-cell">{{ $client->phone }}@if ($client->phone && $client->email)<br>@endif<span class="text-muted">{{ $client->email }}</span></td>
                        <td class="text-center hide-xs">{{ $client->invoices_count }}</td>
                        <td class="text-end fw-semibold text-nowrap hide-xs">₹{{ Money::inr($client->billed ?? 0) }}</td>
                        <td class="row-actions">
                            <a href="{{ route('invoices.create', ['client' => $client->id]) }}" class="btn btn-sm" title="New invoice" aria-label="New invoice for {{ $client->name }}"><i class="bi bi-file-earmark-plus"></i></a>
                            <a href="{{ route('clients.edit', $client) }}" class="btn btn-sm" title="Edit" aria-label="Edit {{ $client->name }}"><i class="bi bi-pencil"></i></a>
                            @if ($client->invoices_count === 0)
                                <form method="POST" action="{{ route('clients.destroy', $client) }}" class="d-inline" data-confirm="{{ $client->name }} will be removed from your clients." data-confirm-title="Delete this client?">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm text-danger" title="Delete" aria-label="Delete {{ $client->name }}"><i class="bi bi-trash"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@if ($clients->hasPages())
    <div class="mt-3">{{ $clients->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
