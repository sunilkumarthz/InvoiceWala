<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Support\MediaLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Media library: logos, signatures and other images kept in public/uploads. */
class MediaController extends Controller
{
    public function index(Request $request)
    {
        // Pick up images copied into public/uploads by hand or restored from a backup.
        MediaLibrary::sync();

        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        $usage = Media::usageMap();
        $filter = in_array($request->query('show'), ['used', 'unused'], true) ? $request->query('show') : null;
        $sort = $request->query('sort') === 'name' ? 'name' : 'newest';

        $media = Media::query()
            ->search($request->query('q'))
            ->when($filter === 'used', fn ($q) => $q->whereIn('path', array_keys($usage)))
            ->when($filter === 'unused', fn ($q) => $q->whereNotIn('path', array_keys($usage)))
            ->when($sort === 'name', fn ($q) => $q->orderByRaw('COALESCE(label, original_name)'), fn ($q) => $q->latest()->orderByDesc('id'))
            ->paginate(24)->withQueryString();

        return view('media.index', [
            'media' => $media,
            'usage' => $usage,
            'stats' => [
                'count' => Media::count(),
                'size' => (int) Media::sum('size'),
                'unused' => Media::whereNotIn('path', array_keys($usage))->count(),
            ],
            'filter' => $filter,
            'sort' => $sort,
        ]);
    }

    /** JSON list for the "Choose from library" picker on the business form. */
    public function picker(Request $request)
    {
        $items = Media::search(is_string($request->query('q')) ? $request->query('q') : null)
            ->latest()->orderByDesc('id')->limit(60)->get();

        return response()->json(['data' => $items->filter->fileExists()->map->toPickerArray()->values()]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => MediaLibrary::rules(),
            'label' => ['nullable', 'string', 'max:120'],
        ], [
            'files.required' => 'Choose at least one image to upload.',
            'files.max' => 'Upload at most 20 images at a time.',
            'files.*.mimes' => 'Only PNG, JPG and WebP images are allowed.',
            'files.*.mimetypes' => 'Only PNG, JPG and WebP images are allowed.',
            'files.*.max' => 'Each image must be 2 MB or smaller.',
            'files.*.dimensions' => 'Images can be at most 4000 × 4000 pixels.',
        ]);

        $files = $request->file('files');
        $label = count($files) === 1 ? $request->input('label') : null;
        $stored = collect($files)->map(fn ($f) => MediaLibrary::store($f, $label));

        if ($request->expectsJson()) {
            return response()->json(['data' => $stored->map->toPickerArray()->values()], 201);
        }

        return redirect()->route('media.index')
            ->with('success', $stored->count() === 1 ? 'Image uploaded.' : $stored->count().' images uploaded.');
    }

    public function update(Request $request, Media $media)
    {
        $data = $request->validate(['label' => ['nullable', 'string', 'max:120']]);
        $media->update(['label' => filled($data['label'] ?? null) ? trim($data['label']) : null]);

        return back()->with('success', 'Image renamed to “'.$media->name().'”.');
    }

    public function destroy(Media $media)
    {
        if ($usages = $media->usages()->map(fn ($u) => $u['business']->name.' ('.Str::lower($u['as']).')')->implode(', ')) {
            return back()->with('error', 'This image is in use by '.$usages.'. Change it there first.');
        }
        MediaLibrary::delete($media);

        return back()->with('success', 'Image deleted.');
    }

    /** Deletes several images at once. Images in use are skipped. */
    public function bulkDestroy(Request $request)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);
        $used = array_keys(Media::usageMap());
        $deleted = 0;
        $skipped = 0;

        DB::transaction(function () use ($data, $used, &$deleted, &$skipped) {
            foreach (Media::whereIn('id', $data['ids'])->get() as $m) {
                if (in_array($m->path, $used, true)) {
                    $skipped++;

                    continue;
                }
                MediaLibrary::delete($m);
                $deleted++;
            }
        });

        $msg = $deleted.' '.Str::plural('image', $deleted).' deleted.';
        if ($skipped) {
            return back()->with('error', $msg.' '.$skipped.' '.Str::plural('image', $skipped).' in use were kept.');
        }

        return back()->with('success', $msg);
    }
}
