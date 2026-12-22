{{-- Media library picker. Open from JS with window.MediaPicker.open(function (item) { ... }) --}}
<div class="modal fade" id="mediaPicker" tabindex="-1" aria-labelledby="mediaPickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-semibold" id="mediaPickerTitle"><i class="bi bi-images me-1"></i> Choose an image</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex gap-2 mb-3">
                    <label class="visually-hidden" for="pickerSearch">Search images</label>
                    <input type="search" id="pickerSearch" class="form-control form-control-sm" placeholder="Search by name">
                    <label class="btn btn-sm btn-primary mb-0 text-nowrap" for="pickerUpload"><i class="bi bi-cloud-arrow-up"></i> Upload</label>
                    <input type="file" id="pickerUpload" accept="image/png,image/jpeg,image/webp" class="visually-hidden">
                </div>
                <div class="text-danger small mb-2 d-none" id="pickerError"></div>
                <div class="picker-grid" id="pickerGrid" aria-live="polite"></div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.MediaPicker = (function () {
    var modalEl = document.getElementById('mediaPicker'), grid = document.getElementById('pickerGrid'),
        search = document.getElementById('pickerSearch'), upload = document.getElementById('pickerUpload'),
        error = document.getElementById('pickerError'), onPick = null, timer = null;
    var listUrl = @json(route('media.picker')), storeUrl = @json(route('media.store'));
    var csrf = document.querySelector('meta[name=csrf-token]').content;

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function fail(msg) { error.textContent = msg; error.classList.toggle('d-none', !msg); }

    function render(items) {
        if (!items.length) {
            grid.innerHTML = '<div class="empty py-4" style="grid-column: 1 / -1"><div class="empty-icon"><i class="bi bi-images"></i></div><h3>No images found</h3><p class="small mb-0">Upload one with the button above.</p></div>';
            return;
        }
        grid.innerHTML = items.map(function (m) {
            return '<button type="button" class="picker-item" data-id="' + esc(m.id) + '">' +
                '<div class="media-thumb"><img src="' + esc(m.url) + '" alt="" loading="lazy"></div>' +
                '<div class="p-name" title="' + esc(m.name) + '">' + esc(m.name) + '</div>' +
                '<div class="p-meta">' + esc([m.dimensions, m.size].filter(Boolean).join(' · ')) + '</div></button>';
        }).join('');
        grid.querySelectorAll('.picker-item').forEach(function (b, i) {
            b.addEventListener('click', function () { choose(items[i]); });
        });
    }

    function load() {
        grid.innerHTML = '<div class="text-center text-muted py-5" style="grid-column: 1 / -1"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>';
        fetch(listUrl + '?q=' + encodeURIComponent(search.value), { headers: { Accept: 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (j) { fail(''); render(j.data); })
            .catch(function () { grid.innerHTML = ''; fail('Could not load the library. Refresh the page and try again.'); });
    }

    function choose(item) {
        bootstrap.Modal.getInstance(modalEl).hide();
        if (onPick) onPick(item);
    }

    search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 250); });

    upload.addEventListener('change', function () {
        var f = upload.files[0];
        if (!f) return;
        if (['image/png', 'image/jpeg', 'image/webp'].indexOf(f.type) === -1 || f.size > 2 * 1024 * 1024) {
            fail('Choose a PNG, JPG or WebP image up to 2 MB.'); upload.value = ''; return;
        }
        var fd = new FormData();
        fd.append('files[]', f);
        fail('');
        grid.insertAdjacentHTML('afterbegin', '<div class="text-center text-muted py-4" style="grid-column: 1 / -1" id="pickerUploading"><span class="spinner-border spinner-border-sm me-2"></span>Uploading…</div>');
        fetch(storeUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                upload.value = '';
                if (!res.ok) { load(); fail(Object.values(res.j.errors || {}).flat().join(' ') || res.j.message || 'Upload failed.'); return; }
                choose(res.j.data[0]);
            })
            .catch(function () { upload.value = ''; load(); fail('Upload failed. Check your connection and try again.'); });
    });

    return {
        open: function (cb) {
            onPick = cb;
            search.value = '';
            fail('');
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            load();
        }
    };
})();
</script>
@endpush
