<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Client has no factory; the sample seeder and this factory create clients directly.
            'client_id' => fn () => Client::create(['name' => fake()->company()])->id,
            'name' => fake()->words(2, true),
            'hourly_rate' => 1000,
            'billable' => true,
            'rounding_minutes' => 0,
            'status' => 'active',
        ];
    }

    public function archived(): static
    {
        return $this->state(fn () => ['status' => 'archived']);
    }
}
