<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#FFFFFF">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('fonts/poppins-400-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/baloo2-600-800-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app-ui.css') }}?v={{ @filemtime(public_path('css/app-ui.css')) }}">
    @stack('head')
</head>
<body>
<a href="#main" class="skip-link">Skip to content</a>
@php
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $nav = [
        ['dashboard', 'dashboard', 'bi-grid-1x2', 'Dashboard'],
        ['time.index', 'time.*', 'bi-clock-history', 'Time Tracker'],
        ['projects.index', 'projects.*', 'bi-folder', 'Projects'],
        ['invoices.index', 'invoices.*', 'bi-file-earmark-text', 'Invoices'],
        ['clients.index', 'clients.*', 'bi-people', 'Clients'],
        ['businesses.index', 'businesses.*', 'bi-building', 'My Businesses'],
        ['media.index', 'media.*', 'bi-images', 'Media'],
    ];
@endphp
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <div class="sidebar-head">
            <a href="{{ route('dashboard') }}" class="brand"><span class="brand-mark"><i class="bi bi-receipt-cutoff"></i></span> {{ config('app.name') }}</a>
            <button type="button" class="btn btn-icon sidebar-close d-lg-none" data-sidebar-close aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="side-cta">
            <a href="{{ route('invoices.create') }}" class="btn btn-primary w-100"><i class="bi bi-plus-lg me-1"></i> New invoice</a>
        </div>
        <div class="nav-section">Workspace</div>
        <nav class="nav flex-column">
            @foreach ($nav as [$route, $match, $icon, $label])
                <a class="nav-link {{ request()->routeIs($match) ? 'active' : '' }}" href="{{ route($route) }}" @if (request()->routeIs($match)) aria-current="page" @endif><i class="bi {{ $icon }}"></i> {{ $label }}</a>
            @endforeach
        </nav>
        <div class="nav-section">Settings</div>
        <nav class="nav flex-column">
            <a class="nav-link {{ request()->routeIs('account') ? 'active' : '' }}" href="{{ route('account') }}" @if (request()->routeIs('account')) aria-current="page" @endif><i class="bi bi-person-gear"></i> Account</a>
        </nav>
        <div class="mt-auto user-card">
            <span class="avatar" aria-hidden="true">{{ $initials ?: '?' }}</span>
            <div class="flex-grow-1 min-w-0">
                <div class="name" title="{{ $user->name }}">{{ $user->name }}</div>
                <div class="email" title="{{ $user->email }}">{{ $user->email }}</div>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="btn btn-sm btn-icon" title="Log out" aria-label="Log out"><i class="bi bi-box-arrow-right"></i></button>
            </form>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

    <main class="main" id="main">
        <header class="topbar">
            <button class="btn btn-light btn-icon d-lg-none" type="button" data-sidebar-toggle aria-label="Menu" aria-controls="sidebar" aria-expanded="false"><i class="bi bi-list fs-5"></i></button>
            <div class="topbar-title">
                @hasSection('crumbs')<div class="crumbs">@yield('crumbs')</div>@endif
                <h1>@yield('title', 'Dashboard')</h1>
            </div>
            <form action="{{ route('invoices.index') }}" method="GET" class="search d-none d-md-block" role="search">
                <i class="bi bi-search"></i>
                <input type="search" name="q" class="form-control form-control-sm" placeholder="Search invoices…" aria-label="Search invoices" value="{{ request()->routeIs('invoices.index') ? request('q') : '' }}" data-global-search>
                <kbd>/</kbd>
            </form>
            @hasSection('actions')<div class="page-actions">@yield('actions')</div>@endif
        </header>

        <div class="content">
            @if ($errors->any())
                <div class="alert alert-danger d-flex gap-2" role="alert">
                    <i class="bi bi-exclamation-octagon-fill mt-1"></i>
                    <div>
                        <strong>Please fix the following:</strong>
                        <ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </div>
    </main>
</div>

{{-- Flash messages --}}
<div class="toast-container app-toasts">
    @foreach (['success' => ['toast-success', 'bi-check-circle-fill'], 'error' => ['toast-error', 'bi-exclamation-circle-fill']] as $key => [$cls, $icon])
        @if (session($key))
            <div class="toast {{ $cls }}" role="{{ $key === 'error' ? 'alert' : 'status' }}" aria-live="{{ $key === 'error' ? 'assertive' : 'polite' }}" aria-atomic="true"
                 data-bs-autohide="{{ $key === 'success' ? 'true' : 'false' }}" data-bs-delay="4500">
                <div class="toast-body"><i class="bi {{ $icon }}"></i><div class="flex-grow-1">{{ session($key) }}</div>
                    <button type="button" class="btn-close btn-close-sm ms-2" data-bs-dismiss="toast" aria-label="Close"></button></div>
            </div>
        @endif
    @endforeach
</div>

{{-- Shared confirmation dialog for [data-confirm] forms --}}
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body p-4">
                <div class="d-flex gap-3">
                    <span class="chip chip-red d-inline-flex align-items-center justify-content-center rounded-3 flex-none" style="width:40px;height:40px"><i class="bi bi-exclamation-triangle"></i></span>
                    <div>
                        <h2 class="h6 fw-semibold mb-1" id="confirmTitle">Are you sure?</h2>
                        <p class="text-muted small mb-0" id="confirmText"></p>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmOk">Delete</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/app-ui.js') }}?v={{ @filemtime(public_path('js/app-ui.js')) }}"></script>
@stack('scripts')
</body>
</html>
