<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TimeEntryApiTest extends TestCase
{
    use RefreshDatabase;

    private function createTokenForUser(User $user): string
    {
        return ApiToken::issue($user, 'Desktop Test Token')[1];
    }

    public function test_desktop_timer_can_start_running_entry_and_sync_every_minute(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $token = $this->createTokenForUser($user);

        $uuid = (string) Str::uuid();

        // 1. Desktop timer starts: sends running entry (ended_at = null)
        $startPayload = [
            'entries' => [
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Fixing bug on checkout',
                    'notes' => 'Investigating session timeout',
                    'started_at' => now()->toIso8601String(),
                    'ended_at' => null,
                    'billable' => true,
                ],
            ],
        ];

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $startPayload);

        $response->assertOk()
            ->assertJsonPath('data.0.status', 'saved')
            ->assertJsonPath('data.0.uuid', $uuid);

        $this->assertDatabaseHas('time_entries', [
            'uuid' => $uuid,
            'project_id' => $project->id,
            'task' => 'Fixing bug on checkout',
            'ended_at' => null,
        ]);

        $entry = TimeEntry::where('uuid', $uuid)->first();
        $this->assertNotNull($entry);
        $this->assertTrue($entry->isRunning());

        // 2. 1-minute auto-sync: sends heartbeat update with the same uuid
        $minutePayload = [
            'entries' => [
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Fixing bug on checkout (in progress)',
                    'started_at' => $entry->started_at->toIso8601String(),
                    'ended_at' => null,
                    'billable' => true,
                ],
            ],
        ];

        $res2 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $minutePayload);

        $res2->assertOk()->assertJsonPath('data.0.status', 'saved');

        // Should still be 1 entry, not duplicated
        $this->assertEquals(1, TimeEntry::where('uuid', $uuid)->count());
        $entry->refresh();
        $this->assertEquals('Fixing bug on checkout (in progress)', $entry->task);
        $this->assertTrue($entry->isRunning());

        // 3. Task change: previous entry ends, and a new entry starts
        $newUuid = (string) Str::uuid();
        $changePayload = [
            'entries' => [
                // Finalize previous task
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Fixing bug on checkout',
                    'started_at' => $entry->started_at->toIso8601String(),
                    'ended_at' => now()->toIso8601String(),
                    'billable' => true,
                ],
                // Start brand new task
                [
                    'uuid' => $newUuid,
                    'project_id' => $project->id,
                    'task' => 'Code review for PR 42',
                    'started_at' => now()->toIso8601String(),
                    'ended_at' => null,
                    'billable' => true,
                ],
            ],
        ];

        $res3 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $changePayload);

        $res3->assertOk();
        $entry->refresh();
        $this->assertFalse($entry->isRunning());
        $this->assertNotNull($entry->ended_at);

        $newEntry = TimeEntry::where('uuid', $newUuid)->first();
        $this->assertNotNull($newEntry);
        $this->assertTrue($newEntry->isRunning());
        $this->assertEquals('Code review for PR 42', $newEntry->task);

        // 4. Discard timer sends deleted: true
        $discardPayload = [
            'entries' => [
                [
                    'uuid' => $newUuid,
                    'project_id' => $project->id,
                    'task' => 'Code review for PR 42',
                    'started_at' => now()->toIso8601String(),
                    'deleted' => true,
                ],
            ],
        ];

        $res4 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $discardPayload);

        $res4->assertOk()->assertJsonPath('data.0.status', 'deleted');
        $this->assertSoftDeleted('time_entries', ['uuid' => $newUuid]);
    }

    public function test_desktop_timer_syncs_combined_duration_after_pause_and_resume(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['hourly_rate' => 1200]);
        $token = $this->createTokenForUser($user);

        $uuid = (string) Str::uuid();

        // Simulate:
        // First interval: 600s (10 min) before pause
        // Resumed interval: 900s (15 min) after pause
        // Combined total: 1500s (25 min)
        $combinedTotalSeconds = 1500;
        $now = now();
        $startedAt = $now->copy()->subSeconds($combinedTotalSeconds);
        $endedAt = $now;

        $syncPayload = [
            'entries' => [
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Fix payment gateway timeout',
                    'notes' => 'Investigated logs, resumed & fixed cURL retry logic',
                    'started_at' => $startedAt->toIso8601String(),
                    'ended_at' => $endedAt->toIso8601String(),
                    'duration_seconds' => $combinedTotalSeconds,
                    'billable' => true,
                ],
            ],
        ];

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $syncPayload);

        $response->assertOk()
            ->assertJsonPath('data.0.status', 'saved')
            ->assertJsonPath('data.0.uuid', $uuid);

        $entry = TimeEntry::where('uuid', $uuid)->first();
        $this->assertNotNull($entry);
        $this->assertEquals($combinedTotalSeconds, $entry->duration_seconds, 'Combined duration must equal 1500s');
        $this->assertEquals($combinedTotalSeconds, $entry->elapsedSeconds(), 'elapsedSeconds must return 1500s');
        $this->assertFalse($entry->isRunning());
        $this->assertEquals('Fix payment gateway timeout', $entry->task);
        $this->assertEquals('Investigated logs, resumed & fixed cURL retry logic', $entry->notes);
    }

    public function test_desktop_timer_combines_and_updates_previously_synced_running_entry(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $token = $this->createTokenForUser($user);

        $uuid = (string) Str::uuid();

        // 1. Initial start
        $startPayload = [
            'entries' => [
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Refactoring database migrations',
                    'started_at' => now()->subMinutes(10)->toIso8601String(),
                    'ended_at' => null,
                    'billable' => true,
                ],
            ],
        ];

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $startPayload)
            ->assertOk();

        // 2. Later, after pause and resume, final combined stop is synced
        $finalDuration = 1800; // 30 minutes total
        $now = now();
        $stopPayload = [
            'entries' => [
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Refactoring database migrations',
                    'notes' => 'All migrations cleaned and verified',
                    'started_at' => $now->copy()->subSeconds($finalDuration)->toIso8601String(),
                    'ended_at' => $now->toIso8601String(),
                    'duration_seconds' => $finalDuration,
                    'billable' => true,
                ],
            ],
        ];

        $res2 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $stopPayload);

        $res2->assertOk()->assertJsonPath('data.0.status', 'saved');

        $this->assertEquals(1, TimeEntry::where('uuid', $uuid)->count());
        $entry = TimeEntry::where('uuid', $uuid)->first();
        $this->assertFalse($entry->isRunning());
        $this->assertEquals(1800, $entry->duration_seconds, 'Duration must be updated to combined 1800s');
    }

    public function test_stopping_task_while_paused_syncs_accumulated_time(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $token = $this->createTokenForUser($user);

        $uuid = (string) Str::uuid();

        // User worked 20 mins (1200s), paused, then clicked stop while paused
        $accumulatedSeconds = 1200;
        $now = now();
        $payload = [
            'entries' => [
                [
                    'uuid' => $uuid,
                    'project_id' => $project->id,
                    'task' => 'Design dashboard wireframes',
                    'notes' => 'Completed wireframes before pause',
                    'started_at' => $now->copy()->subSeconds($accumulatedSeconds)->toIso8601String(),
                    'ended_at' => $now->toIso8601String(),
                    'duration_seconds' => $accumulatedSeconds,
                    'billable' => true,
                ],
            ],
        ];

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), $payload);

        $res->assertOk()->assertJsonPath('data.0.status', 'saved');
        $entry = TimeEntry::where('uuid', $uuid)->first();
        $this->assertNotNull($entry);
        $this->assertEquals(1200, $entry->duration_seconds);
    }

    /** The desktop app splits a longer run into parts of at most 24 hours, which this limit must accept. */
    public function test_sync_accepts_an_entry_of_exactly_24_hours_and_rejects_a_longer_one(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $token = $this->createTokenForUser($user);
        $start = now()->subDays(2)->startOfMinute();
        $entry = fn (string $uuid, int $seconds): array => [
            'uuid' => $uuid,
            'project_id' => $project->id,
            'task' => 'Long run, split by day',
            'started_at' => $start->toIso8601String(),
            'ended_at' => $start->copy()->addSeconds($seconds)->toIso8601String(),
            'duration_seconds' => $seconds,
            'billable' => true,
        ];
        $dayLong = (string) Str::uuid();
        $tooLong = (string) Str::uuid();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.v1.time-entries.sync'), ['entries' => [
                $entry($dayLong, TimeEntry::MAX_SECONDS),
                $entry($tooLong, TimeEntry::MAX_SECONDS + 1),
            ]])
            ->assertOk()
            ->assertJsonPath('data.0.status', 'saved')
            ->assertJsonPath('data.1.status', 'rejected')
            ->assertJsonPath('data.1.errors.ended_at.0', 'One entry can be at most 24 hours long.');

        $this->assertSame(TimeEntry::MAX_SECONDS, TimeEntry::where('uuid', $dayLong)->first()?->duration_seconds);
        $this->assertDatabaseMissing('time_entries', ['uuid' => $tooLong]);
    }
}
