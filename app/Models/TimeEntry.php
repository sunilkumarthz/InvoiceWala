<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\TimeEntryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TimeEntry extends Model
{
    /** @use HasFactory<TimeEntryFactory> */
    use HasFactory, SoftDeletes;

    /** Longest single entry. A longer block is almost always a timer that was left running. */
    public const MAX_SECONDS = 24 * 3600;

    public const SOURCES = ['web' => 'Web', 'desktop' => 'Desktop app'];

    protected $fillable = [
        'uuid', 'project_id', 'user_id', 'task', 'notes', 'started_at', 'ended_at', 'billable', 'source',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'duration_seconds' => 'integer',
        'billable' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (TimeEntry $entry) {
            $entry->uuid = $entry->uuid ?: (string) Str::uuid();
        });

        // The stored duration always matches the start and end times.
        static::saving(function (TimeEntry $entry) {
            $entry->duration_seconds = $entry->ended_at
                ? max(0, (int) $entry->started_at->diffInSeconds($entry->ended_at, false))
                : 0;
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null;
    }

    /** Billed entries are part of an invoice and can no longer be changed. */
    public function isLocked(): bool
    {
        return $this->invoice_id !== null;
    }

    /** In-memory counterpart of scopeUnbilled for the hourly log picker. */
    public function canBeBilled(): bool
    {
        return $this->billable && ! $this->isRunning() && ! $this->isLocked();
    }

    /** Seconds worked so far: the stored duration, or the time since the start for a running timer. */
    public function elapsedSeconds(?CarbonInterface $now = null): int
    {
        if ($this->ended_at) {
            return $this->duration_seconds;
        }

        return min(self::MAX_SECONDS, max(0, (int) $this->started_at->diffInSeconds($now ?? now(), false)));
    }

    /** Entries that started inside [$from, $to). */
    public function scopeStartedBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->where('started_at', '>=', $from)->where('started_at', '<', $to);
    }

    /** Finished, billable entries that are not on an invoice yet. */
    public function scopeUnbilled(Builder $query): Builder
    {
        return $query->whereNull('invoice_id')->where('billable', true)->whereNotNull('ended_at');
    }
}
