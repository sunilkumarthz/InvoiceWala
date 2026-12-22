@extends('layouts.guest')
@section('title', 'Login')

@section('content')
<h1 class="h4 fw-bold mb-1">Welcome back</h1>
<p class="text-muted small mb-4">Sign in to manage your invoices.</p>

@if (session('success'))
    <div class="alert alert-success small py-2"><i class="bi bi-check-circle me-1"></i>{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-warning small py-2"><i class="bi bi-exclamation-circle me-1"></i>{{ session('error') }}</div>
@endif

<form method="POST" action="{{ route('login.attempt') }}" novalidate>
    @csrf
    <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <div class="input-group has-validation">
            <span class="input-group-text"><i class="bi bi-envelope text-muted"></i></span>
            <input type="email" id="email" name="email" value="{{ old('email') }}" maxlength="255"
                   class="form-control @error('email') is-invalid @enderror" required autofocus autocomplete="username" inputmode="email">
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock text-muted"></i></span>
            <input type="password" id="password" name="password" maxlength="255" class="form-control @error('password') is-invalid @enderror" required autocomplete="current-password">
            <button type="button" class="btn btn-light pw-toggle" id="pwToggle" aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button>
        </div>
    </div>
    <div class="form-check mb-4">
        <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))>
        <label class="form-check-label small" for="remember">Keep me signed in on this device</label>
    </div>
    <button class="btn btn-primary w-100 py-2" id="loginBtn"><i class="bi bi-box-arrow-in-right me-1"></i> Sign in</button>
</form>

<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        var t = document.getElementById('pwToggle'), p = document.getElementById('password');
        t.addEventListener('click', function () {
            var show = p.type === 'password';
            p.type = show ? 'text' : 'password';
            t.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            t.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
        document.querySelector('form').addEventListener('submit', function () {
            var b = document.getElementById('loginBtn');
            setTimeout(function () { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Signing in…'; }, 0);
        });
    })();
</script>
@endsection
