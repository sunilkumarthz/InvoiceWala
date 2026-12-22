<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0B1F1A">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('fonts/poppins-400-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/baloo2-600-800-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app-ui.css') }}?v={{ @filemtime(public_path('css/app-ui.css')) }}">
    <style>
        body { min-height: 100vh; min-height: 100svh; display: flex; align-items: center; justify-content: center; padding: 16px;
            background: radial-gradient(1200px 600px at 110% 120%, rgba(14,116,144,.35), transparent 60%), radial-gradient(900px 500px at -10% -20%, rgba(4,217,139,.14), transparent 60%), var(--color-text); }
        .guest-main { max-width: 420px; }
        .guest-card { width: 100%; max-width: 420px; border: 0; border-radius: 16px; box-shadow: 0 24px 60px rgba(0,0,0,.4); }
        .guest-brand { display: flex; align-items: center; justify-content: center; gap: .6rem; min-height: 44px; color: #fff; font-weight: 700; font-size: 1.15rem; margin-bottom: 1.25rem; text-decoration: none; }
        .guest-foot { color: rgba(255,255,255,.72); font-size: .78rem; text-align: center; margin-top: 1.25rem; }
        /* The eye button wears the field's paper fill like the icon add-ons; it turns white on hover. */
        .pw-toggle { --bs-btn-bg: var(--bs-body-bg); --bs-btn-hover-bg: var(--surface); border-color: var(--line); min-width: 44px; }
        .guest-card .form-check { display: flex; align-items: center; gap: .5rem; min-height: 44px; padding-left: 0; }
        .guest-card .form-check-input { float: none; margin: 0; width: 1.25rem; height: 1.25rem; }
    </style>
</head>
<body>
<main class="w-100 guest-main">
    <a href="{{ url('/') }}" class="guest-brand"><span class="brand-mark"><i class="bi bi-receipt-cutoff"></i></span> {{ config('app.name') }}</a>
    <div class="card guest-card">
        <div class="card-body p-4 p-sm-5">
            @yield('content')
        </div>
    </div>
    <div class="guest-foot">&copy; {{ date('Y') }} {{ config('app.name') }}</div>
</main>
</body>
</html>
