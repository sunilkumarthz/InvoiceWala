<?php

namespace App\Models;

use App\Support\DueDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    public const TYPES = [
        'invoice' => 'Invoice',
        'proforma' => 'Proforma Invoice',
        'tax_invoice' => 'Tax Invoice',
    ];

    public const TITLES = [
        'invoice' => 'INVOICE',
        'proforma' => 'PROFORMA INVOICE',
        'tax_invoice' => 'TAX INVOICE',
    ];

    public const TEMPLATES = [
        'modern' => 'Modern (logo, boxes, signature)',
        'classic' => 'Classic GST (HSN, Qty, Rate, Tax columns)',
    ];

    public const STATUSES = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'profile_id', 'client_id', 'type', 'title', 'template', 'number', 'invoice_date', 'due_date',
        'po_number', 'is_gst', 'place_of_supply', 'tax_type', 'subtotal', 'cgst_total', 'sgst_total',
        'igst_total', 'cess_total', 'round_off', 'total', 'notes', 'terms', 'bank_details', 'remarks',
        'show_signature', 'seller', 'buyer', 'status', 'paid_at', 'converted_from_id',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'paid_at' => 'date',
        'is_gst' => 'boolean',
        'show_signature' => 'boolean',
        'seller' => 'array',
        'buyer' => 'array',
        'subtotal' => 'float', 'cgst_total' => 'float', 'sgst_total' => 'float',
        'igst_total' => 'float', 'cess_total' => 'float', 'round_off' => 'float', 'total' => 'float',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort');
    }

    /** Tracked time billed on this invoice. */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** The proforma this invoice was converted from. */
    public function proforma(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_from_id');
    }

    /** Invoices created from this proforma (normally just one). */
    public function conversions(): HasMany
    {
        return $this->hasMany(Invoice::class, 'converted_from_id');
    }

    /**
     * A proforma and the invoice made from it are one "deal": list them once.
     * Hides proformas that already have a final invoice.
     */
    public function scopeWithoutConvertedProformas($query)
    {
        return $query->where(fn ($q) => $q->where('type', '!=', 'proforma')->orWhereDoesntHave('conversions'));
    }

    /**
     * Proforma -> final invoice, keeping the same number (as in the sample PDFs).
     * The due date is one week after the invoice date, moved to Monday when it lands on a weekend.
     *
     * @return array{0: Invoice, 1: bool} the final invoice, and whether it already existed
     */
    public function convertToFinal(?string $poNumber = null, $invoiceDate = null): array
    {
        abort_unless($this->type === 'proforma', 404);
        $date = Carbon::parse($invoiceDate ?? Carbon::today())->startOfDay();

        return DB::transaction(function () use ($poNumber, $date) {
            // Lock the proforma so two clicks cannot create two invoices.
            $proforma = self::with('items', 'profile', 'client')->lockForUpdate()->findOrFail($this->id);
            if ($existing = self::where('converted_from_id', $proforma->id)->first()) {
                return [$existing, true];
            }

            $new = $proforma->replicate(['status', 'paid_at']);
            $new->type = $proforma->is_gst ? 'tax_invoice' : 'invoice';
            $new->title = self::TITLES[$new->type];
            $new->invoice_date = $date;
            $new->due_date = DueDate::from($date);
            $new->po_number = filled($poNumber) ? trim($poNumber) : $proforma->po_number;
            $new->status = 'draft';
            $new->paid_at = null;
            $new->show_signature = true;
            $new->remarks = null;
            $new->converted_from_id = $proforma->id;
            // Print today's business and client details on the final invoice.
            $new->seller = $proforma->profile->snapshot();
            $new->buyer = $proforma->client->snapshot();
            if (self::where('profile_id', $new->profile_id)->where('type', $new->type)->where('number', $new->number)->exists()) {
                $profile = Profile::lockForUpdate()->findOrFail($new->profile_id);
                $new->number = $profile->suggestedNumber($date);
                $profile->increment('next_number');
            }
            $new->save();
            $new->items()->createMany($proforma->items->map->only((new InvoiceItem)->getFillable())->all());
            $proforma->update(['status' => 'sent']);

            return [$new, false];
        });
    }

    /** All documents of the same deal, proforma first. */
    public function group(): Collection
    {
        if ($this->type === 'proforma') {
            return collect([$this, $this->conversions()->first()])->filter()->values();
        }

        return collect([$this->proforma, $this])->filter()->values();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function taxTotal(): float
    {
        return round($this->cgst_total + $this->sgst_total + $this->igst_total + $this->cess_total, 2);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['draft', 'sent']) && $this->type !== 'proforma'
            && $this->due_date && $this->due_date->lt(today());
    }

    public function fileName(): string
    {
        $prefix = $this->type === 'proforma' ? 'Proforma-Invoice-' : 'Invoice-';

        return $prefix.trim(preg_replace('/[^A-Za-z0-9\-]+/', '-', $this->number), '-').'.pdf';
    }

    /** Real (non-proforma, non-cancelled) invoices, used for revenue figures. */
    public function scopeBillable($query)
    {
        return $query->where('type', '!=', 'proforma')->where('status', '!=', 'cancelled');
    }
}
