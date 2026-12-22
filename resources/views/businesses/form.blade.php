@extends('layouts.app')
@section('title', $business->exists ? 'Edit '.$business->name : 'Add business')
@section('crumbs')<a href="{{ route('businesses.index') }}">My Businesses</a>@endsection
@php use App\Models\Invoice; @endphp

@section('content')
<form method="POST" enctype="multipart/form-data" action="{{ $business->exists ? route('businesses.update', $business) : route('businesses.store') }}" data-dirty-guard novalidate>
    @csrf
    @if ($business->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card mb-3">
                <div class="card-header">Business details <span class="text-muted fw-normal small">· printed as “Billed by”</span></div>
                <div class="card-body row g-3">
                    <div class="col-12">
                        <label class="form-label req" for="b-name">Name</label>
                        <input id="b-name" name="name" value="{{ old('name', $business->name) }}" maxlength="255" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="b-address">Address</label>
                        <textarea id="b-address" name="address" rows="4" maxlength="1000" class="form-control" placeholder="Each line prints exactly as written">{{ old('address', $business->address) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-state">State</label>
                        <select id="b-state" name="state" class="form-select @error('state') is-invalid @enderror">
                            <option value="">Select a state</option>
                            @foreach ($states as $s)<option @selected(old('state', $business->state) === $s)>{{ $s }}</option>@endforeach
                        </select>
                        <div class="form-text">Decides CGST + SGST (same state) or IGST (other state).</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-country">Country</label>
                        <input id="b-country" name="country" value="{{ old('country', $business->country) }}" maxlength="100" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-gstin">GSTIN</label>
                        <input id="b-gstin" name="gstin" maxlength="15" value="{{ old('gstin', $business->gstin) }}" class="form-control text-uppercase font-monospace @error('gstin') is-invalid @enderror" placeholder="Leave blank if not registered">
                        @error('gstin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-pan">PAN</label>
                        <input id="b-pan" name="pan" maxlength="15" value="{{ old('pan', $business->pan) }}" class="form-control text-uppercase font-monospace @error('pan') is-invalid @enderror">
                        @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-phone">Phone</label>
                        <input id="b-phone" type="tel" name="phone" maxlength="50" value="{{ old('phone', $business->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-email">Email</label>
                        <input id="b-email" type="email" name="email" maxlength="255" value="{{ old('email', $business->email) }}" class="form-control @error('email') is-invalid @enderror">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Invoice defaults</div>
                <div class="card-body row g-3">
                    <div class="col-12">
                        <label class="form-label" for="b-bank">Bank &amp; payment details</label>
                        <textarea id="b-bank" name="bank_details" rows="6" maxlength="2000" class="form-control" placeholder="Account name, number, IFSC, UPI ID…">{{ old('bank_details', $business->bank_details) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-notes">Default notes</label>
                        <textarea id="b-notes" name="default_notes" rows="3" maxlength="2000" class="form-control">{{ old('default_notes', $business->default_notes) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="b-terms">Default terms</label>
                        <textarea id="b-terms" name="default_terms" rows="3" maxlength="2000" class="form-control">{{ old('default_terms', $business->default_terms) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="b-jur">Footer / jurisdiction line</label>
                        <input id="b-jur" name="jurisdiction" value="{{ old('jurisdiction', $business->jurisdiction) }}" maxlength="255" class="form-control" placeholder="Subject to Rajasthan jurisdiction only">
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card mb-3">
                <div class="card-header">Numbering &amp; layout</div>
                <div class="card-body row g-3">
                    <div class="col-md-7">
                        <label class="form-label req" for="b-format">Number format</label>
                        <input id="b-format" name="number_format" value="{{ old('number_format', $business->number_format) }}" maxlength="40" class="form-control font-monospace @error('number_format') is-invalid @enderror" required>
                        @error('number_format')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label req" for="b-next">Next number</label>
                        <input id="b-next" type="number" min="1" max="99999999" name="next_number" value="{{ old('next_number', $business->next_number) }}" class="form-control @error('next_number') is-invalid @enderror" required>
                        @error('next_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <div class="small bg-light border rounded-3 p-2">
                            Next invoice will be <strong id="numberPreview" class="font-monospace">{{ $business->suggestedNumber() }}</strong>
                        </div>
                        <div class="form-text">
                            Tokens: <code>{N}</code> counter, <code>{NNN}</code> zero padded (007), <code>{FY}</code> 26-27,
                            <code>{FYFULL}</code> 2026-27, <code>{YYYY}</code> year, <code>{MM}</code> month.
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="b-tpl">Default layout</label>
                        <select id="b-tpl" name="default_template" class="form-select">
                            @foreach (Invoice::TEMPLATES as $k => $v)<option value="{{ $k }}" @selected(old('default_template', $business->default_template) === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Logo &amp; signature</span>
                    <a href="{{ route('media.index') }}" class="small fw-medium text-decoration-none" target="_blank" rel="noopener">Media library <i class="bi bi-box-arrow-up-right"></i></a>
                </div>
                <div class="card-body row g-3">
                    @foreach (['logo' => 'Logo', 'signature' => 'Signature'] as $key => $label)
                        @php $path = $business->{$key.'_path'}; @endphp
                        <div class="col-12" data-image-field="{{ $key }}">
                            <div class="form-label">{{ $label }}</div>
                            <div class="image-field">
                                <div class="preview" data-preview>
                                    @if ($path)
                                        <img src="{{ asset($path) }}" alt="Current {{ strtolower($label) }}">
                                    @else
                                        <span class="none">None</span>
                                    @endif
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-sm btn-light" data-choose><i class="bi bi-images"></i> Choose from library</button>
                                    <label class="btn btn-sm btn-light mb-0" for="b-{{ $key }}"><i class="bi bi-upload"></i> Upload new</label>
                                    <button type="button" class="btn btn-sm btn-link text-danger {{ $path ? '' : 'd-none' }}" data-remove>Remove</button>
                                </div>
                            </div>
                            <input id="b-{{ $key }}" type="file" name="{{ $key }}" accept="image/png,image/jpeg,image/webp" class="visually-hidden" data-file>
                            <input type="hidden" name="{{ $key }}_media_id" value="{{ old($key.'_media_id') }}" data-media-id>
                            <input type="hidden" name="remove_{{ $key }}" value="0" data-remove-flag>
                            @error($key)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            @error($key.'_media_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                    <div class="col-12 form-text mt-0">PNG, JPG or WebP up to 2 MB. A transparent PNG looks best. New uploads are added to the media library.</div>
                </div>
            </div>

            <div class="d-flex gap-2 justify-content-end">
                <a href="{{ route('businesses.index') }}" class="btn btn-light">Cancel</a>
                <button class="btn btn-primary"><i class="bi bi-check2"></i> Save business</button>
            </div>
        </div>
    </div>
</form>

@include('media._picker')
@endsection

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
    // Live preview of the next number, mirroring App\Support\InvoiceNumber.
    var fmt = document.getElementById('b-format'), next = document.getElementById('b-next'), out = document.getElementById('numberPreview');
    function render() {
        var d = new Date(), y = d.getFullYear(), start = d.getMonth() >= 3 ? y : y - 1, n = String(parseInt(next.value, 10) || 1);
        var s = (fmt.value || '')
            .split('{FYFULL}').join(start + '-' + String(start + 1).slice(-2))
            .split('{FY}').join(String(start).slice(-2) + '-' + String(start + 1).slice(-2))
            .split('{YYYY}').join(String(y))
            .split('{MM}').join(String(d.getMonth() + 1).padStart(2, '0'))
            .replace(/\{(N+)\}/g, function (_, p) { return n.padStart(p.length, '0'); });
        out.textContent = s || '—';
    }
    fmt.addEventListener('input', render); next.addEventListener('input', render); render();

    // Logo / signature fields: upload a new file, pick from the media library, or remove.
    document.querySelectorAll('[data-image-field]').forEach(function (field) {
        var preview = field.querySelector('[data-preview]'), file = field.querySelector('[data-file]'),
            mediaId = field.querySelector('[data-media-id]'), removeFlag = field.querySelector('[data-remove-flag]'),
            removeBtn = field.querySelector('[data-remove]');
        function show(src) {
            preview.innerHTML = '';
            if (src) { var img = new Image(); img.src = src; img.alt = ''; preview.appendChild(img); }
            else { preview.innerHTML = '<span class="none">None</span>'; }
            removeBtn.classList.toggle('d-none', !src);
        }
        file.addEventListener('change', function () {
            var f = file.files[0];
            if (!f) return;
            if (['image/png', 'image/jpeg', 'image/webp'].indexOf(f.type) === -1 || f.size > 2 * 1024 * 1024) {
                alert('Choose a PNG, JPG or WebP image up to 2 MB.'); file.value = ''; return;
            }
            mediaId.value = ''; removeFlag.value = '0';
            show(URL.createObjectURL(f));
        });
        removeBtn.addEventListener('click', function () {
            file.value = ''; mediaId.value = ''; removeFlag.value = '1';
            show(null);
            field.closest('form').dispatchEvent(new Event('change'));
        });
        field.querySelector('[data-choose]').addEventListener('click', function () {
            window.MediaPicker.open(function (item) {
                file.value = ''; removeFlag.value = '0'; mediaId.value = item.id;
                show(item.url);
                field.closest('form').dispatchEvent(new Event('change'));
            });
        });
    });
})();
</script>
@endpush
