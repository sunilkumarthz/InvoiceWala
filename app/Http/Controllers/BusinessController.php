<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Media;
use App\Models\Profile;
use App\Support\IndianStates;
use App\Support\MediaLibrary;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Manages "Billed by" business profiles (model: Profile). */
class BusinessController extends Controller
{
    public function index()
    {
        $businesses = Profile::withCount('invoices')->orderBy('name')->get();

        return view('businesses.index', compact('businesses'));
    }

    public function create()
    {
        return view('businesses.form', [
            'business' => new Profile(['country' => 'India', 'number_format' => 'INV-{NNN}', 'next_number' => 1, 'default_template' => 'modern']),
            'states' => IndianStates::names(),
        ]);
    }

    public function store(Request $request)
    {
        $business = Profile::create($this->validated($request));
        $this->handleUploads($request, $business);

        return redirect()->route('businesses.index')->with('success', 'Business profile created.');
    }

    public function edit(Profile $business)
    {
        return view('businesses.form', ['business' => $business, 'states' => IndianStates::names()]);
    }

    public function update(Request $request, Profile $business)
    {
        $business->update($this->validated($request));
        $this->handleUploads($request, $business);

        return redirect()->route('businesses.index')->with('success', 'Business profile updated.');
    }

    public function destroy(Profile $business)
    {
        if ($business->invoices()->exists()) {
            return back()->with('error', 'This business has invoices and cannot be deleted.');
        }
        // The logo and signature stay in the media library for other businesses.
        $business->delete();

        return redirect()->route('businesses.index')->with('success', 'Business profile deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'state' => ['nullable', 'string', Rule::in(IndianStates::names())],
            'country' => ['nullable', 'string', 'max:100'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Za-z0-9]{13}$/'],
            'pan' => ['nullable', 'string', 'max:15', 'alpha_num'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-\s\/,.]*$/'],
            'bank_details' => ['nullable', 'string', 'max:2000'],
            'default_notes' => ['nullable', 'string', 'max:2000'],
            'default_terms' => ['nullable', 'string', 'max:2000'],
            'jurisdiction' => ['nullable', 'string', 'max:255'],
            'number_format' => ['required', 'string', 'max:40', 'regex:/\{N+\}/'],
            'next_number' => ['required', 'integer', 'min:1', 'max:99999999'],
            'default_template' => ['required', Rule::in(array_keys(Invoice::TEMPLATES))],
            // Upload a new image, or pick one from the media library.
            'logo' => ['nullable', ...MediaLibrary::rules()],
            'signature' => ['nullable', ...MediaLibrary::rules()],
            'logo_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'signature_media_id' => ['nullable', 'integer', 'exists:media,id'],
        ], [
            'number_format.regex' => 'The number format must contain a counter such as {N} or {NNN}.',
            'gstin.regex' => 'A GSTIN starts with a two-digit state code followed by 13 letters or digits.',
        ]);

        $data['gstin'] = isset($data['gstin']) ? strtoupper($data['gstin']) : null;
        $data['pan'] = isset($data['pan']) ? strtoupper($data['pan']) : null;
        $data['country'] = $data['country'] ?? 'India';
        if (empty($data['state']) && $data['gstin']) {
            $data['state'] = IndianStates::fromGstin($data['gstin']);
        }

        return collect($data)->except(['logo', 'signature', 'logo_media_id', 'signature_media_id'])->all();
    }

    /**
     * Sets the logo and signature from a new upload, a library pick or a removal.
     * Files are never deleted here: they stay in the media library.
     */
    private function handleUploads(Request $request, Profile $business): void
    {
        foreach (['logo' => 'logo_path', 'signature' => 'signature_path'] as $input => $field) {
            if ($request->hasFile($input)) {
                $business->$field = MediaLibrary::store($request->file($input), $business->name.' '.$input)->path;
            } elseif ($id = $request->integer($input.'_media_id')) {
                $business->$field = Media::findOrFail($id)->path;
            } elseif ($request->boolean('remove_'.$input)) {
                $business->$field = null;
            }
        }
        $business->save();
    }
}
