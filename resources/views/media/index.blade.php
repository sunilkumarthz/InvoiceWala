@extends('layouts.app')
@section('title', 'Media library')
@php
    use Illuminate\Support\Str;
    $mb = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : number_format($b / 1024, 0).' KB';
    $filters = ['' => 'All', 'used' => 'In use', 'unused' => 'Unused'];
@endphp

@section('actions')
    <button type="button" class="btn btn-primary btn-sm" data-pick-files><i class="bi bi-cloud-arrow-up"></i><span class="hide-xs"> Upload images</span></button>
@endsection

@section('content')
{{-- Upload --}}
<form method="POST" action="{{ route('media.store') }}" enctype="multipart/form-data" id="uploadForm" class="mb-3">
    @csrf
    <label class="dropzone" id="dropzone" for="fileInput">
        <input type="file" id="fileInput" name="files[]" accept="image/png,image/jpeg,image/webp" multiple class="visually-hidden">
        <span class="dz-icon"><i class="bi bi-cloud-arrow-up"></i></span>
        <span class="dz-title">Drop images here or <u>browse</u></span>
        <span class="dz-hint">PNG, JPG or WebP · up to 2 MB each · 20 at a time</span>
        <span class="dz-busy"><span class="spinner-border spinner-border-sm me-2"></span>Uploading…</span>
    </label>
</form>

<div class="row g-3 mb-3">
    <div class="col-4"><div class="mini-stat"><span>Images</span><strong>{{ number_format($stats['count']) }}</strong></div></div>
    <div class="col-4"><div class="mini-stat"><span>Space used</span><strong>{{ $mb($stats['size']) }}</strong></div></div>
    <div class="col-4"><div class="mini-stat"><span>Unused</span><strong>{{ number_format($stats['unused']) }}</strong></div></div>
</div>

{{-- Toolbar --}}
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <ul class="nav doc-tabs border-0 me-auto">
        @foreach ($filters as $key => $label)
            <li class="nav-item"><a class="nav-link py-2 {{ (string) $filter === $key ? 'active' : '' }}" href="{{ route('media.index', array_filter(['show' => $key, 'q' => request('q'), 'sort' => $sort === 'name' ? 'name' : null])) }}">{{ $label }}</a></li>
        @endforeach
    </ul>
    <form method="GET" class="d-flex gap-2" role="search">
        @if ($filter)<input type="hidden" name="show" value="{{ $filter }}">@endif
        <label class="visually-hidden" for="media-q">Search images</label>
        <input id="media-q" type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search by name" style="width: 200px">
        <label class="visually-hidden" for="media-sort">Sort</label>
        <select id="media-sort" name="sort" class="form-select form-select-sm" style="width: auto" onchange="this.form.submit()">
            <option value="newest" @selected($sort === 'newest')>Newest first</option>
            <option value="name" @selected($sort === 'name')>Name A–Z</option>
        </select>
        <button class="btn btn-sm btn-dark"><i class="bi bi-search"></i></button>
    </form>
</div>

{{-- Bulk actions --}}
<form method="POST" action="{{ route('media.bulk-destroy') }}" id="bulkForm" data-confirm="The selected images will be deleted permanently. Images in use are kept." data-confirm-title="Delete selected images?">
    @csrf @method('DELETE')
    <div class="bulk-bar" id="bulkBar">
        <span><strong id="bulkCount">0</strong> selected</span>
        <button type="button" class="btn btn-sm btn-light" id="bulkClear">Clear</button>
        <button class="btn btn-sm btn-danger"><i class="bi bi-trash"></i> Delete selected</button>
    </div>
</form>

@if ($media->isEmpty())
    <div class="card">
        <div class="empty">
            <div class="empty-icon"><i class="bi bi-images"></i></div>
            @if (request('q') || $filter)
                <h3>No images match</h3>
                <a href="{{ route('media.index') }}" class="btn btn-light btn-sm mt-2">Show all images</a>
            @else
                <h3>Your media library is empty</h3>
                <p class="small mb-3">Upload logos, signatures and stamps once, then pick them for any business.</p>
                <button type="button" class="btn btn-primary btn-sm" data-pick-files><i class="bi bi-cloud-arrow-up"></i> Upload images</button>
            @endif
        </div>
    </div>
@else
    <div class="media-grid">
        @foreach ($media as $m)
            @php $uses = $usage[$m->path] ?? []; $missing = ! $m->fileExists(); @endphp
            <div class="media-card {{ $uses ? 'is-used' : '' }}">
                <div class="media-thumb">
                    @if ($missing)
                        <div class="text-center text-muted small"><i class="bi bi-file-earmark-x fs-3 d-block"></i>File missing</div>
                    @else
                        <img src="{{ $m->url() }}" alt="{{ $m->name() }}" loading="lazy">
                    @endif
                    @unless ($uses)
                        <input type="checkbox" class="form-check-input media-check" name="ids[]" value="{{ $m->id }}" form="bulkForm" aria-label="Select {{ $m->name() }}">
                    @endunless
                    @if ($uses)
                        <span class="media-badge" title="{{ implode(', ', $uses) }}"><i class="bi bi-link-45deg"></i> In use</span>
                    @endif
                </div>
                <div class="media-body">
                    <div class="media-name text-truncate" title="{{ $m->name() }}">{{ $m->name() }}</div>
                    <div class="media-meta">{{ strtoupper(Str::after($m->mime, '/')) }} · {{ $m->humanSize() }}@if ($m->width) · {{ $m->width }}×{{ $m->height }}@endif</div>
                    @if ($uses)
                        <div class="media-uses text-truncate" title="{{ implode(', ', $uses) }}">{{ implode(', ', $uses) }}</div>
                    @else
                        <div class="media-uses text-muted">Not used yet</div>
                    @endif
                </div>
                <div class="media-actions">
                    @unless ($missing)
                        <a href="{{ $m->url() }}" target="_blank" rel="noopener" class="btn btn-sm" title="Open full size" aria-label="Open {{ $m->name() }}"><i class="bi bi-arrows-fullscreen"></i></a>
                        <button type="button" class="btn btn-sm" title="Copy link" aria-label="Copy link" data-copy="{{ $m->url() }}"><i class="bi bi-link"></i></button>
                    @endunless
                    <button type="button" class="btn btn-sm" title="Rename" aria-label="Rename {{ $m->name() }}"
                            data-rename="{{ route('media.update', $m) }}" data-name="{{ $m->label }}" data-placeholder="{{ pathinfo($m->original_name, PATHINFO_FILENAME) }}"><i class="bi bi-pencil"></i></button>
                    @if ($uses)
                        <button type="button" class="btn btn-sm ms-auto" disabled title="In use by {{ implode(', ', $uses) }}"><i class="bi bi-lock"></i></button>
                    @else
                        <form method="POST" action="{{ route('media.destroy', $m) }}" class="ms-auto" data-confirm="“{{ $m->name() }}” will be deleted permanently." data-confirm-title="Delete this image?">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm text-danger" title="Delete" aria-label="Delete {{ $m->name() }}"><i class="bi bi-trash"></i></button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    @if ($media->hasPages())
        <div class="mt-3">{{ $media->links('pagination::bootstrap-5') }}</div>
    @endif
@endif

{{-- Rename dialog --}}
<div class="modal fade" id="renameModal" tabindex="-1" aria-labelledby="renameTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form method="POST" class="modal-content" id="renameForm">
            @csrf @method('PATCH')
            <div class="modal-header border-0 pb-0"><h2 class="modal-title h6 fw-semibold" id="renameTitle">Rename image</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <label class="form-label" for="renameInput">Name</label>
                <input id="renameInput" name="label" maxlength="120" class="form-control">
                <div class="form-text">Leave empty to use the file name.</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('uploadForm'), input = document.getElementById('fileInput'), zone = document.getElementById('dropzone');
    var maxBytes = {{ \App\Support\MediaLibrary::MAX_KB }} * 1024, allowed = ['image/png', 'image/jpeg', 'image/webp'];

    function submitFiles(files) {
        var bad = Array.from(files).filter(function (f) { return allowed.indexOf(f.type) === -1 || f.size > maxBytes; });
        if (bad.length) { alert(bad.map(function (f) { return f.name; }).join(', ') + '\n\nOnly PNG, JPG or WebP images up to 2 MB can be uploaded.'); input.value = ''; return; }
        if (files.length > 20) { alert('Upload at most 20 images at a time.'); input.value = ''; return; }
        zone.classList.add('busy');
        form.submit();
    }
    document.querySelectorAll('[data-pick-files]').forEach(function (b) { b.addEventListener('click', function () { input.click(); }); });
    input.addEventListener('change', function () { if (input.files.length) submitFiles(input.files); });
    ['dragenter', 'dragover'].forEach(function (ev) { zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('over'); }); });
    zone.addEventListener('drop', function (e) {
        if (!e.dataTransfer.files.length) return;
        var dt = new DataTransfer();
        Array.from(e.dataTransfer.files).forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
        submitFiles(input.files);
    });

    // Bulk selection
    var bar = document.getElementById('bulkBar'), count = document.getElementById('bulkCount');
    function syncBulk() {
        var n = document.querySelectorAll('.media-check:checked').length;
        count.textContent = n;
        bar.classList.toggle('show', n > 0);
        document.querySelectorAll('.media-check').forEach(function (c) { c.closest('.media-card').classList.toggle('selected', c.checked); });
    }
    document.addEventListener('change', function (e) { if (e.target.classList.contains('media-check')) syncBulk(); });
    document.getElementById('bulkClear').addEventListener('click', function () { document.querySelectorAll('.media-check').forEach(function (c) { c.checked = false; }); syncBulk(); });

    // Rename
    var renameModal = document.getElementById('renameModal'), renameForm = document.getElementById('renameForm'), renameInput = document.getElementById('renameInput');
    document.querySelectorAll('[data-rename]').forEach(function (b) {
        b.addEventListener('click', function () {
            renameForm.action = b.dataset.rename;
            renameInput.value = b.dataset.name || '';
            renameInput.placeholder = b.dataset.placeholder || '';
            bootstrap.Modal.getOrCreateInstance(renameModal).show();
        });
    });
    renameModal.addEventListener('shown.bs.modal', function () { renameInput.focus(); renameInput.select(); });

    // Copy link
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(b.dataset.copy).then(function () {
                var icon = b.innerHTML; b.innerHTML = '<i class="bi bi-check2 text-success"></i>';
                setTimeout(function () { b.innerHTML = icon; }, 1200);
            });
        });
    });
})();
</script>
@endpush
