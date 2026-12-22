<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $fillable = [
        'sort', 'description', 'hsn_sac', 'qty', 'unit', 'rate', 'amount',
        'gst_rate', 'cgst', 'sgst', 'igst', 'cess_rate', 'cess', 'total',
    ];

    protected $casts = [
        'qty' => 'float', 'rate' => 'float', 'amount' => 'float', 'gst_rate' => 'float',
        'cgst' => 'float', 'sgst' => 'float', 'igst' => 'float', 'cess_rate' => 'float',
        'cess' => 'float', 'total' => 'float',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
