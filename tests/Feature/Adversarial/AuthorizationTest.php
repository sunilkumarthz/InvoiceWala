<?php

namespace Tests\Feature\Adversarial;

use App\Models\ApiToken;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

/** Tries to reach every route without signing in, without a CSRF token, or with a bad API token. */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_ROUTES = ['login', 'login.attempt'];

    private function user(): User
    {
        $this->seed(InvoiceFixtureSeeder::class);

        return User::first();
    }

    /** @return list<RouteDefinition> routes defined by this app (not by packages) */
    private function appRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), function (RouteDefinition $route) {
            $action = $route->getActionName();

            return str_starts_with($action, 'App\\Http\\Controllers\\') || $route->uri() === '/';
        }));
    }

    /** Fills every {parameter} with a real id so the request reaches the controller. */
    private function url(RouteDefinition $route, array $ids): string
    {
        return '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) ($ids[$m[1]] ?? 1), $route->uri()), '/');
    }

    private function ids(User $user): array
    {
        $project = Project::factory()->create(['client_id' => Client::first()->id]);
        $entry = TimeEntry::factory()->create(['project_id' => $project->id, 'user_id' => $user->id]);
        $media = Media::create(['path' => 'uploads/none.png', 'original_name' => 'none.png', 'mime' => 'image/png', 'size' => 1]);

        return [
            'invoice' => Invoice::first()->id,
            'client' => Client::first()->id,
            'business' => Profile::first()->id,
            'project' => $project->id,
            'time' => $entry->id,
            'media' => $media->id,
            'token' => ApiToken::issue($user, 'Desktop')[0]->id,
        ];
    }

    /** A fingerprint of every business table, to prove a request changed nothing. */
    private function fingerprint(): array
    {
        $tables = ['users', 'profiles', 'clients', 'invoices', 'invoice_items', 'projects', 'time_entries', 'api_tokens'];

        return collect($tables)->mapWithKeys(fn ($t) => [$t => md5(DB::table($t)->orderBy('id')->get()->toJson())])->all();
    }

    public function test_guests_are_sent_to_login_or_refused_on_every_route(): void
    {
        $user = $this->user();
        $ids = $this->ids($user);
        $before = $this->fingerprint();
        $checked = 0;

        foreach ($this->appRoutes() as $route) {
            if (in_array($route->getName(), self::PUBLIC_ROUTES, true) || $route->uri() === '/') {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $url = $this->url($route, $ids);

            if (str_starts_with($route->uri(), 'api/')) {
                $this->json($method, $url)->assertUnauthorized();
            } else {
                $this->call($method, $url)->assertRedirect(route('login'));
            }
            $checked++;
        }

        $this->assertGreaterThan(55, $checked, 'Every app route should be checked.');
        $this->assertSame($before, $this->fingerprint(), 'A guest request changed data.');
    }

    public function test_every_write_route_needs_a_valid_csrf_token(): void
    {
        $user = $this->user();
        $ids = $this->ids($user);
        $before = $this->fingerprint();
        // CSRF checking is off in tests; switching the environment turns it back on (see HardeningTest).
        $this->app->instance('env', 'local');
        $checked = 0;

        foreach ($this->appRoutes() as $route) {
            $method = collect($route->methods())->first(fn ($m) => ! in_array($m, ['GET', 'HEAD'], true));
            if (! $method || str_starts_with($route->uri(), 'api/') || $route->getName() === 'login.attempt') {
                continue;
            }
            $response = $this->actingAs($user)->from('/dashboard')
                ->call($method, $this->url($route, $ids), ['_token' => 'forged', 'name' => 'Changed', 'status' => 'paid']);
            $response->assertRedirect();
            $response->assertSessionHas('error', 'Your session expired. Please try again.');
            $checked++;
        }

        $this->assertGreaterThan(20, $checked);
        $this->assertSame($before, $this->fingerprint(), 'A forged request changed data.');
    }

    public function test_get_requests_never_change_data(): void
    {
        $user = $this->user();
        $ids = $this->ids($user);
        $before = $this->fingerprint();

        foreach ($this->appRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || str_starts_with($route->uri(), 'api/') || $route->getName() === 'login') {
                continue;
            }
            $status = $this->actingAs($user)->get($this->url($route, $ids).'?from=1&profile_id=1')->getStatusCode();
            $this->assertLessThan(500, $status, $route->uri());
        }

        $this->assertSame($before, $this->fingerprint());
    }

    public function test_api_refuses_missing_malformed_revoked_and_misplaced_tokens(): void
    {
        $user = $this->user();
        [$token, $plain] = ApiToken::issue($user, 'Desktop');
        [$revoked, $revokedPlain] = ApiToken::issue($user, 'Old laptop');
        $revoked->delete();

        $bad = [
            [],
            ['Authorization' => 'Bearer'],
            ['Authorization' => 'Bearer '],
            ['Authorization' => 'Basic '.base64_encode('admin@example.com:password')],
            ['Authorization' => 'Bearer '.substr($plain, 4)],          // without the iwt_ prefix
            ['Authorization' => 'Bearer '.$plain.'x'],                 // one character too many
            ['Authorization' => 'Bearer '.strtoupper($plain)],         // tokens are case sensitive
            ['Authorization' => 'Bearer iwt_'.str_repeat('A', 300)],   // oversized
            ['Authorization' => 'Bearer '.$revokedPlain],
            ['Authorization' => 'Bearer '.hash('sha256', $plain)],     // the stored hash is not a token
            ['X-Api-Token' => $plain],
            ['Authorization' => 'Token '.$plain],
        ];
        foreach ($bad as $headers) {
            $this->withHeaders($headers)->getJson('/api/v1/me')->assertUnauthorized();
            $this->flushHeaders();
            RateLimiter::clear('api-token-failures:127.0.0.1');
        }

        // A token in the query string or the body is ignored.
        $this->getJson('/api/v1/me?api_token='.$plain)->assertUnauthorized();
        $this->postJson('/api/v1/time-entries/sync', ['api_token' => $plain, 'entries' => []])->assertUnauthorized();

        // A signed-in browser session does not open the API either.
        $this->actingAs($user)->getJson('/api/v1/me')->assertUnauthorized();

        $this->withToken($plain)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertNotNull($token->fresh()->last_used_at);
    }

    public function test_guessing_api_tokens_is_rate_limited(): void
    {
        $user = $this->user();
        [, $plain] = ApiToken::issue($user, 'Desktop');

        $statuses = [];
        for ($i = 0; $i < 25; $i++) {
            $statuses[] = $this->withToken('iwt_'.str_repeat((string) ($i % 10), 48))->getJson('/api/v1/me')->getStatusCode();
        }

        $this->assertContains(429, $statuses, 'Wrong tokens should be throttled.');
        $this->assertSame(401, $statuses[0]);
    }

    public function test_valid_token_is_rate_limited_per_minute(): void
    {
        $user = $this->user();
        [, $plain] = ApiToken::issue($user, 'Desktop');

        for ($i = 0; $i < 120; $i++) {
            $this->withToken($plain)->getJson('/api/v1/me')->assertOk();
        }
        $this->withToken($plain)->getJson('/api/v1/me')->assertTooManyRequests();
    }

    public function test_cannot_revoke_another_users_token(): void
    {
        $user = $this->user();
        $other = User::factory()->create();
        [$token] = ApiToken::issue($other, 'Their laptop');

        $this->actingAs($user)->delete(route('account.tokens.destroy', $token))->assertForbidden();
        $this->assertModelExists($token);
    }

    public function test_project_invoice_bills_only_that_projects_time(): void
    {
        $user = $this->user();
        $client = Client::first();
        $mine = Project::factory()->create(['client_id' => $client->id, 'hourly_rate' => 1000]);
        $other = Project::factory()->create(['client_id' => $client->id, 'hourly_rate' => 1000]);
        $start = now()->subDays(2)->setTime(10, 0);
        $myEntry = TimeEntry::factory()->create(['project_id' => $mine->id, 'started_at' => $start, 'ended_at' => $start->copy()->addHour()]);
        $otherEntry = TimeEntry::factory()->create(['project_id' => $other->id, 'started_at' => $start, 'ended_at' => $start->copy()->addHour()]);

        $this->actingAs($user)->post(route('projects.invoice.store', $mine), [
            'profile_id' => Profile::first()->id, 'from' => $start->toDateString(), 'to' => today()->toDateString(),
            'grouping' => 'task', 'rate' => 1000, 'invoice_date' => today()->toDateString(),
            // Ids of another project's time in the body are ignored.
            'entries' => [$otherEntry->id], 'project_id' => $other->id,
        ])->assertRedirect();

        $this->assertNotNull($myEntry->fresh()->invoice_id);
        $this->assertNull($otherEntry->fresh()->invoice_id);
    }

    public function test_api_sync_cannot_change_invoiced_time(): void
    {
        $user = $this->user();
        [, $plain] = ApiToken::issue($user, 'Desktop');
        $entry = TimeEntry::factory()->create(['invoice_id' => Invoice::first()->id, 'task' => 'Billed work']);

        $this->withToken($plain)->postJson('/api/v1/time-entries/sync', ['entries' => [
            ['uuid' => strtoupper($entry->uuid), 'deleted' => true],
            ['uuid' => $entry->uuid, 'project_id' => $entry->project_id, 'task' => 'Rewritten', 'started_at' => now()->subHour()->toIso8601String()],
        ]])->assertOk()->assertJsonPath('data.0.status', 'locked')->assertJsonPath('data.1.status', 'locked');

        $this->assertSame('Billed work', $entry->fresh()->task);
        $this->assertFalse($entry->fresh()->trashed());
    }
}
