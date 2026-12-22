<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $fillable = ['name', 'address', 'state', 'country', 'gstin', 'pan', 'email', 'phone'];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function snapshot(): array
    {
        return $this->only(['name', 'address', 'state', 'country', 'gstin', 'pan', 'email', 'phone']);
    }

    /** The oldest client with this name, ignoring case, outer spaces and repeated inner spaces. */
    public static function findByName(string $name): ?self
    {
        $wanted = self::nameKey($name);

        return self::query()->orderBy('id')->cursor()
            ->first(fn (self $client): bool => self::nameKey($client->name) === $wanted);
    }

    /** "  Acme   CORP " and "acme corp" give the same key. */
    private static function nameKey(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
    }
}
