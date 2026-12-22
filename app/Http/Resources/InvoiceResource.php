<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->number,
            'profile_id' => $this->profile_id,
            'client_id' => $this->client_id,
            'client_name' => $this->client?->name ?? 'Unknown Client',
            'type' => $this->type,
            'total_amount' => (float) $this->total,
            'subtotal' => (float) $this->subtotal,
            // The desktop app shows unpaid invoices past their due date as overdue.
            'status' => $this->isOverdue() ? 'overdue' : ($this->status ?? 'draft'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'invoice_date' => $this->invoice_date?->format('Y-m-d'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
