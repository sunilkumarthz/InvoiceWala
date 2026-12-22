@extends('layouts.guest')
@section('title', $title)

@section('content')
<div class="text-center">
    <div class="empty-icon mx-auto mb-3" style="display:flex"><i class="bi {{ $icon ?? 'bi-exclamation-circle' }}"></i></div>
    <div class="text-muted small fw-semibold mb-1">Error {{ $code }}</div>
    <h1 class="h4 fw-bold mb-2">{{ $title }}</h1>
    <p class="text-muted mb-4">{{ $message }}</p>
    <div class="d-flex gap-2 justify-content-center">
        @if (($code ?? 0) != 503)
            <a href="javascript:history.back()" class="btn btn-light">Go back</a>
            <a href="{{ url('/') }}" class="btn btn-primary">{{ auth()->check() ? 'Dashboard' : 'Login' }}</a>
        @else
            <a href="{{ url()->current() }}" class="btn btn-primary">Try again</a>
        @endif
    </div>
</div>
@endsection
