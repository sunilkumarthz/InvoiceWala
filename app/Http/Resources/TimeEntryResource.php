<?php

namespace App\Http\Resources;

use App\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TimeEntry */
class TimeEntryResource extends JsonResource
{
    /**
     * Times are ISO 8601 with the offset, e.g. 2026-11-03T10:00:00+05:30.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'project_id' => $this->project_id,
            'task' => $this->task,
            'notes' => $this->notes,
            'started_at' => $this->started_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'duration_seconds' => $this->duration_seconds,
            'billable' => $this->billable,
            'invoiced' => $this->invoice_id !== null,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->number),
            'source' => $this->source,
            'deleted' => $this->deleted_at !== null,
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
