<?php

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Project */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'client' => ['id' => $this->client_id, 'name' => $this->client?->name],
            'billing_type' => $this->billing_type ?? 'hourly',
            'billing_type_label' => $this->billingTypeLabel(),
            'hourly_rate' => $this->hourly_rate,
            'monthly_hours' => $this->monthly_hours,
            'monthly_fee' => $this->monthly_fee,
            'fixed_cost' => $this->fixed_cost,
            'budget_hours' => $this->budget_hours,
            'billable' => $this->billable,
            'status' => $this->status,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
