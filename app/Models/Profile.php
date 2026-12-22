<?php

namespace App\Models;

use App\Support\InvoiceNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profile extends Model
{
    protected $fillable = [
        'name', 'address', 'state', 'country', 'gstin', 'pan', 'email', 'phone',
        'logo_path', 'signature_path', 'bank_details', 'default_notes', 'default_terms',
        'jurisdiction', 'number_format', 'next_number', 'default_template',
    ];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function suggestedNumber($date = null): string
    {
        return InvoiceNumber::format($this->number_format, (int) $this->next_number, $date);
    }

    public function snapshot(): array
    {
        return $this->only(['name', 'address', 'state', 'country', 'gstin', 'pan', 'email', 'phone', 'jurisdiction']);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset($this->logo_path) : null;
    }

    public function signatureUrl(): ?string
    {
        return $this->signature_path ? asset($this->signature_path) : null;
    }

    /** Base64 data URI so the same image works in the browser preview and in dompdf. */
    public static function dataUri(?string $path): ?string
    {
        if (! $path || ! is_file($full = public_path($path))) {
            return null;
        }

        return 'data:'.(mime_content_type($full) ?: 'image/png').';base64,'.base64_encode(file_get_contents($full));
    }
}
