<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * A finished one-hour entry that started yesterday at 10:00.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->subDay()->setTime(10, 0);

        return [
            'project_id' => Project::factory(),
            'task' => fake()->sentence(3),
            'started_at' => $start,
            'ended_at' => $start->copy()->addHour(),
            'billable' => true,
            'source' => 'web',
        ];
    }

    /** Starts at the given time and lasts the given number of minutes. */
    public function lasting(int $minutes, mixed $start = null): static
    {
        return $this->state(function () use ($minutes, $start) {
            $from = $start ? now()->parse($start) : now()->subDay()->setTime(10, 0);

            return ['started_at' => $from, 'ended_at' => $from->copy()->addMinutes($minutes)];
        });
    }

    public function running(): static
    {
        return $this->state(fn () => ['started_at' => now()->subMinutes(20), 'ended_at' => null]);
    }

    public function nonBillable(): static
    {
        return $this->state(fn () => ['billable' => false]);
    }
}
