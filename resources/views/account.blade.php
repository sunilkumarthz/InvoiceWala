@extends('layouts.app')
@section('title', 'Account')

@section('content')
<form method="POST" action="{{ route('account.update') }}" novalidate>
    @csrf @method('PUT')
    <div class="row g-3 mb-4" style="max-width: 980px;">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Profile</div>
                <div class="card-body row g-3">
                    <div class="col-12">
                        <label class="form-label req" for="a-name">Name</label>
                        <input id="a-name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" class="form-control @error('name') is-invalid @enderror" required autocomplete="name">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label req" for="a-email">Login email</label>
                        <input id="a-email" type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" class="form-control @error('email') is-invalid @enderror" required autocomplete="username">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Changing the email needs your current password.</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Password</div>
                <div class="card-body row g-3">
                    <div class="col-12">
                        <label class="form-label" for="a-current">Current password</label>
                        <input id="a-current" type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password">
                        @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="a-new">New password</label>
                        <input id="a-new" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="a-confirm">Confirm new password</label>
                        <input id="a-confirm" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                    </div>
                    <div class="col-12 form-text mt-1">Leave these empty to keep your password. A new password signs out your other devices.</div>
                </div>
            </div>
        </div>
        <div class="col-12 d-flex justify-content-end">
            <button class="btn btn-primary"><i class="bi bi-check2"></i> Save changes</button>
        </div>
    </div>
</form>

<div class="row g-3" style="max-width: 980px;">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-cpu me-2"></i> Desktop Timer API Tokens (IW-Timer)</span>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    Generate an API token to connect the <strong>IW-Timer</strong> desktop application. The desktop timer syncs projects and records your tracked hours automatically.
                </p>

                @if (session('plain_token'))
                    <div class="alert alert-success d-flex flex-column gap-2 mb-3">
                        <div class="fw-semibold"><i class="bi bi-key-fill me-1"></i> Your new API Token (Copy now):</div>
                        <div class="input-group">
                            <input type="text" id="plain-token-field" class="form-control font-monospace" value="{{ session('plain_token') }}" readonly>
                            <button class="btn btn-outline-success" type="button" onclick="navigator.clipboard.writeText(document.getElementById('plain-token-field').value); this.innerText='Copied!';">Copy Token</button>
                        </div>
                        <small class="text-muted">This token will NOT be shown again. Paste it in your IW-Timer Desktop App settings.</small>
                    </div>
                @endif

                <form method="POST" action="{{ route('account.tokens.store') }}" class="row g-2 align-items-center mb-3">
                    @csrf
                    <div class="col-sm-8 col-md-6">
                        <input type="text" name="token_name" class="form-control form-control-sm" placeholder="Device / Token name (e.g. Work PC)" required maxlength="100">
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg me-1"></i> Generate New Token</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead>
                            <tr class="text-muted small">
                                <th>Token Name</th>
                                <th>Created</th>
                                <th>Last Used</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tokens ?? [] as $t)
                                <tr>
                                    <td class="fw-medium"><i class="bi bi-shield-check text-success me-1"></i> {{ $t->name }}</td>
                                    <td class="small text-muted">{{ $t->created_at->format('d M Y, H:i') }}</td>
                                    <td class="small text-muted">{{ $t->last_used_at ? $t->last_used_at->diffForHumans() : 'Never' }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('account.tokens.destroy', $t) }}" onsubmit="return confirm('Revoke this token? The desktop app using it will be disconnected.');">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-link text-danger p-0 small text-decoration-none"><i class="bi bi-trash"></i> Revoke</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center py-3 text-muted small">No API tokens created yet. Generate one above to connect IW-Timer.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
