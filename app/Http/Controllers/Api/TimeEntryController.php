<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TimeEntryResource;
use App\Models\TimeEntry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Two-way sync for the desktop timer.
 *
 * - GET  /api/v1/time-entries       sends entries changed since a cursor (deleted ones included).
 * - POST /api/v1/time-entries/sync  receives a batch of new, changed or deleted entries keyed by uuid.
 */
class TimeEntryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'since' => ['nullable', 'date'],
            'after_id' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $limit = (int) ($data['limit'] ?? 200);

        $query = TimeEntry::withTrashed()->with('invoice:id,number')->orderBy('updated_at')->orderBy('id');
        if (! empty($data['since'])) {
            $since = Carbon::parse($data['since'])->setTimezone(config('app.timezone'));
            $afterId = (int) ($data['after_id'] ?? 0);
            $query->where(fn ($q) => $q->where('updated_at', '>', $since)
                ->orWhere(fn ($same) => $same->where('updated_at', $since)->where('id', '>', $afterId)));
        } else {
            // First sync of a new install: the last 90 days and anything still running.
            $query->withoutTrashed()->where(fn ($q) => $q->where('started_at', '>=', now()->subDays(90)->startOfDay())->orWhereNull('ended_at'));
        }

        $entries = $query->limit($limit + 1)->get();
        $hasMore = $entries->count() > $limit;
        $entries = $entries->take($limit)->values();
        $last = $entries->last();

        return TimeEntryResource::collection($entries)->additional(['meta' => [
            'has_more' => $hasMore,
            'cursor' => $last ? ['since' => $last->updated_at->toIso8601String(), 'after_id' => $last->id] : null,
            'server_time' => now()->toIso8601String(),
        ]])->response();
    }

    /**
     * Each entry gets its own result, so one bad entry does not block the rest:
     * saved, deleted, locked (already invoiced, server copy returned) or rejected (with errors).
     */
    public function sync(Request $request): JsonResponse
    {
        $request->validate([
            'entries' => ['present', 'array', 'max:500'],
        ]);

        $results = [];
        foreach ($request->input('entries') as $payload) {
            $results[] = $this->syncOne(is_array($payload) ? $payload : [], $request);
        }

        return response()->json(['data' => $results, 'meta' => ['server_time' => now()->toIso8601String()]]);
    }

    /** @return array{uuid: ?string, status: string, errors?: array<string, list<string>>, entry?: array<string, mixed>} */
    private function syncOne(array $payload, Request $request, bool $retried = false): array
    {
        $uuid = is_string($payload['uuid'] ?? null) ? strtolower($payload['uuid']) : null;
        if (! $uuid || ! Str::isUuid($uuid)) {
            return ['uuid' => $uuid, 'status' => 'rejected', 'errors' => ['uuid' => ['A valid uuid is required.']]];
        }

        $existing = TimeEntry::withTrashed()->with('invoice:id,number')->where('uuid', $uuid)->first();

        // Invoiced time is final. The app replaces its copy with this one.
        if ($existing?->isLocked()) {
            return $this->result($uuid, 'locked', $existing, $request);
        }

        if (filter_var($payload['deleted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            if ($existing && ! $existing->trashed()) {
                $existing->delete();
            }

            return $existing ? $this->result($uuid, 'deleted', $existing, $request) : ['uuid' => $uuid, 'status' => 'deleted'];
        }

        // Deleted on the website: the deletion wins and the app removes its copy.
        if ($existing?->trashed()) {
            return $this->result($uuid, 'deleted', $existing, $request);
        }

        $validator = Validator::make($payload, [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'task' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'billable' => ['nullable', 'boolean'],
        ]);
        $validator->after(function ($v) use ($payload) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $start = Carbon::parse($payload['started_at']);
            if ($start->gt(now()->addMinutes(5))) {
                $v->errors()->add('started_at', 'The start time is in the future.');
            }
            if (! empty($payload['ended_at']) && $start->diffInSeconds(Carbon::parse($payload['ended_at'])) > TimeEntry::MAX_SECONDS) {
                $v->errors()->add('ended_at', 'One entry can be at most 24 hours long.');
            }
        });
        if ($validator->fails()) {
            return ['uuid' => $uuid, 'status' => 'rejected', 'errors' => $validator->errors()->toArray()];
        }

        $data = $validator->validated();
        $timezone = config('app.timezone');
        $entry = $existing ?? new TimeEntry(['uuid' => $uuid, 'source' => 'desktop']);
        $entry->fill([
            'project_id' => (int) $data['project_id'],
            'task' => trim($data['task']),
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            'started_at' => Carbon::parse($data['started_at'])->setTimezone($timezone),
            'ended_at' => ! empty($data['ended_at']) ? Carbon::parse($data['ended_at'])->setTimezone($timezone) : null,
            'billable' => (bool) ($data['billable'] ?? true),
        ]);
        if (! $entry->exists) {
            $entry->user()->associate($request->user());
        }

        try {
            $entry->save();
            $entry->touch();
        } catch (UniqueConstraintViolationException $e) {
            // The same new entry arrived twice at the same moment: update the copy that won.
            if ($retried) {
                throw $e;
            }

            return $this->syncOne($payload, $request, true);
        }

        return $this->result($uuid, 'saved', $entry, $request);
    }

    private function result(string $uuid, string $status, TimeEntry $entry, Request $request): array
    {
        return ['uuid' => $uuid, 'status' => $status, 'entry' => (new TimeEntryResource($entry))->resolve($request)];
    }
}
