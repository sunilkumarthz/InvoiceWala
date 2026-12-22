<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public const STATUSES = [
        'active' => 'Active',
        'archived' => 'Archived',
    ];

    public const BILLING_HOURLY = 'hourly';

    public const BILLING_MONTHLY_HOURS = 'monthly_hours';

    public const BILLING_FIXED_COST = 'fixed_cost';

    public const BILLING_TYPES = [
        self::BILLING_HOURLY => 'Hourly Billing',
        self::BILLING_MONTHLY_HOURS => 'Monthly Fixed Hours',
        self::BILLING_FIXED_COST => 'Fixed Cost',
    ];

    /** Billing increments: each time entry is rounded up to this many minutes on the invoice. */
    public const ROUNDING = [
        0 => 'Exact time',
        6 => 'Up to 6 minutes (0.1 hour)',
        15 => 'Up to 15 minutes',
        30 => 'Up to 30 minutes',
        60 => 'Up to 1 hour',
    ];

    protected $fillable = [
        'client_id', 'profile_id', 'name', 'code', 'billing_type',
        'hourly_rate', 'monthly_hours', 'monthly_fee', 'fixed_cost',
        'billable', 'rounding_minutes', 'billing_cycle_day', 'budget_hours', 'status', 'description',
    ];

    protected $casts = [
        'hourly_rate' => 'float',
        'monthly_hours' => 'float',
        'monthly_fee' => 'float',
        'fixed_cost' => 'float',
        'billable' => 'boolean',
        'rounding_minutes' => 'integer',
        'billing_cycle_day' => 'integer',
        'budget_hours' => 'float',
    ];

    public function billingTypeLabel(): string
    {
        return self::BILLING_TYPES[$this->billing_type ?? self::BILLING_HOURLY] ?? 'Hourly Billing';
    }

    public function isHourly(): bool
    {
        return ($this->billing_type ?? self::BILLING_HOURLY) === self::BILLING_HOURLY;
    }

    public function isMonthlyHours(): bool
    {
        return ($this->billing_type ?? '') === self::BILLING_MONTHLY_HOURS;
    }

    public function isFixedCost(): bool
    {
        return ($this->billing_type ?? '') === self::BILLING_FIXED_COST;
    }

    /**
     * What one hour of this project's time is worth on the Time page and in its CSV export.
     * The hourly rate when one is set; otherwise a monthly-hours project spreads its monthly fee over
     * its monthly hours, and a fixed-cost project spreads its fixed cost over its budget hours (50 when none).
     */
    public function effectiveHourlyRate(): float
    {
        $hourlyRate = (float) ($this->hourly_rate ?? 0);
        if ($hourlyRate > 0) {
            return $hourlyRate;
        }
        if ($this->isMonthlyHours()) {
            return (float) ($this->monthly_fee ?? 0) / max(1, (float) $this->monthly_hours);
        }
        if ($this->isFixedCost()) {
            return (float) ($this->fixed_cost ?? 0) / max(1, (float) ($this->budget_hours ?: 50));
        }

        return $hourlyRate;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** The business that bills this work. */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    /** "Client · Project", used in pickers. */
    public function label(): string
    {
        return ($this->client?->name ? $this->client->name.' · ' : '').$this->name;
    }
}
