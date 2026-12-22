<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Stores, registers and deletes the images kept in public/uploads. */
class MediaLibrary
{
    public const DIR = 'uploads';

    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public const MAX_KB = 2048;

    /** Validation rules for one uploaded image. Raster only: SVG can carry scripts. */
    public static function rules(): array
    {
        return ['file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:'.implode(',', array_keys(self::MIMES)),
            'max:'.self::MAX_KB, 'dimensions:max_width=4000,max_height=4000'];
    }

    public static function store(UploadedFile $file, ?string $label = null): Media
    {
        $mime = $file->getMimeType();
        // The extension comes from the detected file type, never from the uploaded name.
        $ext = self::MIMES[$mime] ?? 'png';
        $original = Str::limit(basename((string) $file->getClientOriginalName()), 200, '');
        $base = Str::slug(Str::limit(pathinfo($original, PATHINFO_FILENAME), 40, '')) ?: 'image';
        $name = $base.'-'.Str::lower(Str::random(12)).'.'.$ext;

        File::ensureDirectoryExists(public_path(self::DIR));
        $size = (int) $file->getSize();
        [$w, $h] = @getimagesize($file->getRealPath()) ?: [null, null];
        $file->move(public_path(self::DIR), $name);

        return Media::create([
            'path' => self::DIR.'/'.$name,
            'original_name' => $original ?: $name,
            'label' => filled($label) ? Str::limit(trim($label), 120, '') : null,
            'mime' => $mime,
            'size' => $size,
            'width' => $w,
            'height' => $h,
        ]);
    }

    /** Registers image files that are in public/uploads but not yet in the library. */
    public static function sync(): int
    {
        $dir = public_path(self::DIR);
        if (! File::isDirectory($dir)) {
            return 0;
        }
        $known = Media::pluck('path')->flip();
        $added = 0;
        foreach (File::files($dir) as $f) {
            $path = self::DIR.'/'.$f->getFilename();
            if (isset($known[$path]) || ! self::isSafeName($f->getFilename())) {
                continue;
            }
            $mime = File::mimeType($f->getPathname());
            if (! isset(self::MIMES[$mime])) {
                continue;
            }
            [$w, $h] = @getimagesize($f->getPathname()) ?: [null, null];
            Media::create([
                'path' => $path, 'original_name' => $f->getFilename(), 'mime' => $mime,
                'size' => $f->getSize(), 'width' => $w, 'height' => $h,
            ]);
            $added++;
        }

        return $added;
    }

    /** Deletes the record and its file. Only plain image files inside public/uploads are touched. */
    public static function delete(Media $media): void
    {
        if (str_starts_with($media->path, self::DIR.'/') && self::isSafeName(substr($media->path, strlen(self::DIR) + 1))) {
            File::delete(public_path($media->path));
        }
        $media->delete();
    }

    private static function isSafeName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]+\.(png|jpe?g|webp)$/i', $name);
    }
}
