<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['path', 'original_name', 'label', 'mime', 'size', 'width', 'height'];

    protected $casts = ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];

    public function url(): string
    {
        return asset($this->path);
    }

    public function name(): string
    {
        return $this->label ?: pathinfo($this->original_name, PATHINFO_FILENAME);
    }

    public function fileExists(): bool
    {
        return is_file(public_path($this->path));
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1).' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }

    /** Businesses using this image, each with what it is used as (Logo / Signature). */
    public function usages(): Collection
    {
        return Profile::where('logo_path', $this->path)->orWhere('signature_path', $this->path)
            ->orderBy('name')->get(['id', 'name', 'logo_path', 'signature_path'])
            ->flatMap(fn (Profile $p) => array_values(array_filter([
                $p->logo_path === $this->path ? ['business' => $p, 'as' => 'Logo'] : null,
                $p->signature_path === $this->path ? ['business' => $p, 'as' => 'Signature'] : null,
            ])));
    }

    /** path => list of "Business (Logo)" labels, for every image in use. */
    public static function usageMap(): array
    {
        $map = [];
        foreach (Profile::orderBy('name')->get(['name', 'logo_path', 'signature_path']) as $p) {
            if ($p->logo_path) {
                $map[$p->logo_path][] = $p->name.' (logo)';
            }
            if ($p->signature_path) {
                $map[$p->signature_path][] = $p->name.' (signature)';
            }
        }

        return $map;
    }

    public function isUsed(): bool
    {
        return Profile::where('logo_path', $this->path)->orWhere('signature_path', $this->path)->exists();
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }
        $like = '%'.addcslashes(mb_substr($term, 0, 100), '%_\\').'%';

        return $q->where(fn ($w) => $w->where('label', 'like', $like)->orWhere('original_name', 'like', $like));
    }

    public function toPickerArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name(),
            'url' => $this->url(),
            'size' => $this->humanSize(),
            'dimensions' => $this->width ? $this->width.' × '.$this->height : null,
        ];
    }
}
