@extends('layouts.app')
@section('title', $client->exists ? 'Edit client' : 'New client')
@section('crumbs')<a href="{{ route('clients.index') }}">Clients</a>@if ($client->exists) / <a href="{{ route('clients.show', $client) }}">{{ $client->name }}</a>@endif @endsection

@section('content')
<form method="POST" action="{{ $client->exists ? route('clients.update', $client) : route('clients.store') }}" data-dirty-guard novalidate>
    @csrf
    @if ($client->exists) @method('PUT') @endif
    <div class="card" style="max-width: 860px;">
        <div class="card-body row g-3">
            <div class="col-12">
                <label class="form-label req" for="c-name">Name or company</label>
                <input id="c-name" name="name" value="{{ old('name', $client->name) }}" class="form-control @error('name') is-invalid @enderror" required maxlength="255" autofocus>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="c-address">Address</label>
                <textarea id="c-address" name="address" rows="4" maxlength="1000" class="form-control @error('address') is-invalid @enderror" placeholder="Each line prints exactly as written on the invoice">{{ old('address', $client->address) }}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="c-state">State</label>
                <select id="c-state" name="state" class="form-select @error('state') is-invalid @enderror">
                    <option value="">Select a state</option>
                    @foreach ($states as $s)<option @selected(old('state', $client->state) === $s)>{{ $s }}</option>@endforeach
                </select>
                <div class="form-text">Used as the GST place of supply. Filled from the GSTIN if left empty.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="c-country">Country</label>
                <input id="c-country" name="country" value="{{ old('country', $client->country) }}" class="form-control" maxlength="100">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="c-gstin">GSTIN</label>
                <input id="c-gstin" name="gstin" maxlength="15" value="{{ old('gstin', $client->gstin) }}" class="form-control text-uppercase font-monospace @error('gstin') is-invalid @enderror" placeholder="08ABCDE1234F1Z5">
                @error('gstin')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="c-pan">PAN</label>
                <input id="c-pan" name="pan" maxlength="15" value="{{ old('pan', $client->pan) }}" class="form-control text-uppercase font-monospace @error('pan') is-invalid @enderror">
                @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="c-phone">Phone</label>
                <input id="c-phone" type="tel" name="phone" maxlength="50" value="{{ old('phone', $client->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="c-email">Email</label>
                <input id="c-email" type="email" name="email" maxlength="255" value="{{ old('email', $client->email) }}" class="form-control @error('email') is-invalid @enderror">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="card-footer d-flex gap-2 justify-content-end">
            <a href="{{ $client->exists ? route('clients.show', $client) : route('clients.index') }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary"><i class="bi bi-check2"></i> Save client</button>
        </div>
    </div>
</form>
@endsection
