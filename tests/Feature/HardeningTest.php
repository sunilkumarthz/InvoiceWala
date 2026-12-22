<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $this->seed(InvoiceFixtureSeeder::class);

        return User::first();
    }

    public function test_security_headers_are_sent(): void
    {
        $res = $this->get(route('login'))->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('Referrer-Policy', 'same-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", $res->headers->get('Content-Security-Policy'));

        $this->getJson('/api/v1/me')->assertUnauthorized()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_inline_scripts_run_only_with_this_requests_nonce(): void
    {
        $user = $this->user();
        $nonces = [];

        foreach ([route('dashboard'), route('invoices.preview', Invoice::first())] as $url) {
            $res = $this->actingAs($user)->get($url)->assertOk();
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]{40})';/", $res->headers->get('Content-Security-Policy'));
            preg_match("/'nonce-([A-Za-z0-9]{40})'/", $res->headers->get('Content-Security-Policy'), $m);
            $nonces[] = $m[1];

            preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>/i', $res->getContent(), $inline);
            $this->assertNotEmpty($inline[0], "$url has an inline script to check");
            foreach ($inline[0] as $tag) {
                $this->assertStringContainsString('nonce="'.$m[1].'"', $tag, "$url: $tag");
            }
        }

        $this->assertNotSame($nonces[0], $nonces[1], 'each request gets its own nonce');
    }

    public function test_views_have_no_inline_handlers_javascript_links_or_scripts_without_nonce(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $html = $file->getContents();
            $name = $file->getRelativePathname();
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*["\']/i', $html, "$name: inline event handler (blocked by the CSP)");
            $this->assertStringNotContainsStringIgnoringCase('javascript:', $html, "$name: javascript: link (blocked by the CSP)");
            $this->assertDoesNotMatchRegularExpression('/<script\b(?![^>]*\b(src|nonce)=)[^>]*>/i', $html, "$name: inline <script> without nonce=\"{{ Vite::cspNonce() }}\"");
        }
    }

    public function test_private_storage_has_no_download_or_upload_route(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));
    }

    public function test_session_cookie_is_https_only_by_default_on_an_https_site(): void
    {
        $this->assertTrue($this->sessionConfigWith(['APP_URL' => 'https://invoices.example.com'])['secure']);
        $this->assertFalse($this->sessionConfigWith(['APP_URL' => 'http://localhost'])['secure']);
        $this->assertFalse($this->sessionConfigWith(['APP_URL' => 'https://invoices.example.com', 'SESSION_SECURE_COOKIE' => 'false'])['secure']);
        $this->assertTrue($this->sessionConfigWith(['APP_URL' => 'http://localhost', 'SESSION_SECURE_COOKIE' => 'true'])['secure']);
    }

    /**
     * Reads config/session.php as if only the given values were set for APP_URL and SESSION_SECURE_COOKIE.
     *
     * @param  array<string, string>  $env
     * @return array<string, mixed>
     */
    private function sessionConfigWith(array $env): array
    {
        $saved = [];
        foreach (['APP_URL', 'SESSION_SECURE_COOKIE'] as $key) {
            $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null];
            unset($_SERVER[$key], $_ENV[$key]);
            if (isset($env[$key])) {
                $_SERVER[$key] = $_ENV[$key] = $env[$key];
            }
        }

        try {
            return require config_path('session.php');
        } finally {
            foreach ($saved as $key => [$server, $environment]) {
                unset($_SERVER[$key], $_ENV[$key]);
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
                if ($environment !== null) {
                    $_ENV[$key] = $environment;
                }
            }
        }
    }

    public function test_signed_in_pages_are_not_cached(): void
    {
        $user = $this->user();
        $cache = $this->actingAs($user)->get(route('dashboard'))->assertOk()->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cache);
    }

    public function test_csv_cells_cannot_run_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", InvoiceController::csvCell('=HYPERLINK("x")'));
        $this->assertSame("'+1", InvoiceController::csvCell('+1'));
        $this->assertSame("'@SUM(A1)", InvoiceController::csvCell('@SUM(A1)'));
        $this->assertSame('Acme', InvoiceController::csvCell('Acme'));
        $this->assertSame(-5.5, InvoiceController::csvCell(-5.5));

        $user = $this->user();
        Client::first()->update(['name' => '=cmd|calc']);
        Invoice::query()->update(['buyer' => null]);
        $csv = $this->actingAs($user)->get(route('invoices.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
    }

    public function test_bad_filter_values_do_not_break_the_list(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get(route('invoices.index', [
            'from' => 'not-a-date', 'to' => '2026-13-45', 'status' => 'nope', 'type' => ['x'], 'q' => '%_\\', 'profile_id' => 'abc',
        ]))->assertOk();
        $this->actingAs($user)->get(route('invoices.export', ['from' => "'; drop table invoices; --"]))->assertOk();
        $this->actingAs($user)->getJson(route('invoices.next-number', ['profile_id' => Profile::first()->id, 'date' => 'garbage']))->assertStatus(422);
        $this->actingAs($user)->get(route('clients.index', ['q' => '%']))->assertOk();
        $this->actingAs($user)->get(route('clients.index', ['q' => ['x']]))->assertOk();
    }

    public function test_expired_csrf_token_redirects_with_message(): void
    {
        $user = $this->user();
        // Turn CSRF checking back on for this request (it is off in tests by default).
        $this->app->instance('env', 'local');
        $res = $this->actingAs($user)->from(route('clients.create'))
            ->withHeader('Referer', route('clients.create'))
            ->call('POST', route('clients.store'), ['name' => 'X', '_token' => 'wrong']);
        $res->assertRedirect(route('clients.create'));
        $res->assertSessionHas('error', 'Your session expired. Please try again.');
    }

    public function test_logo_upload_rejects_svg_and_php(): void
    {
        $user = $this->user();
        $business = Profile::first();
        $payload = fn ($file) => [
            'name' => $business->name, 'state' => $business->state, 'number_format' => $business->number_format,
            'next_number' => $business->next_number, 'default_template' => 'modern', 'logo' => $file,
        ];

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($user)->put(route('businesses.update', $business), $payload($svg))->assertSessionHasErrors('logo');

        $php = UploadedFile::fake()->createWithContent('logo.png.php', '<?php echo 1;');
        $this->actingAs($user)->put(route('businesses.update', $business), $payload($php))->assertSessionHasErrors('logo');

        $png = UploadedFile::fake()->image('logo.png', 200, 80);
        $this->actingAs($user)->put(route('businesses.update', $business), $payload($png))->assertSessionHasNoErrors();
        $path = $business->fresh()->logo_path;
        $this->assertMatchesRegularExpression('#^uploads/[a-z0-9-]+-[a-z0-9]{12}\.png$#', $path);
        $this->assertFileExists(public_path($path));
        @unlink(public_path($path));
    }

    public function test_business_number_format_needs_a_counter(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post(route('businesses.store'), [
            'name' => 'Bad', 'number_format' => 'INV-FIXED', 'next_number' => 1, 'default_template' => 'modern',
        ])->assertSessionHasErrors('number_format');
    }

    public function test_changing_email_needs_current_password(): void
    {
        $user = $this->user();
        $this->actingAs($user)->put(route('account.update'), ['name' => 'A', 'email' => 'new@example.com'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('admin@example.com', $user->fresh()->email);

        $this->actingAs($user)->put(route('account.update'), ['name' => 'A', 'email' => 'new@example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $user->fresh()->email);

        // Name-only change needs no password.
        $this->actingAs($user->fresh())->put(route('account.update'), ['name' => 'Renamed', 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();
    }

    public function test_login_is_locked_after_repeated_failures(): void
    {
        $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'wrong']);
        }
        $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Too many failed attempts. Try again in 5 minute(s).']);
        $this->assertGuest();
    }

    public function test_duplicate_invoice_number_is_rejected_cleanly(): void
    {
        $user = $this->user();
        $existing = Invoice::where('type', 'invoice')->first();
        $this->actingAs($user)->post(route('invoices.store'), [
            'profile_id' => $existing->profile_id, 'client_id' => $existing->client_id, 'type' => 'invoice', 'title' => 'INVOICE',
            'template' => 'modern', 'number' => $existing->number, 'invoice_date' => today()->toDateString(), 'status' => 'draft',
            'items' => [['description' => 'X', 'qty' => 1, 'rate' => 10]],
        ])->assertSessionHasErrors('number');
    }

    public function test_converting_a_proforma_twice_creates_one_invoice(): void
    {
        $user = $this->user();
        $proforma = Invoice::where('type', 'proforma')->whereDoesntHave('conversions')->first()
            ?? tap(Invoice::where('type', 'proforma')->first(), fn ($p) => $p->conversions()->delete());

        $this->actingAs($user)->post(route('invoices.convert', $proforma))->assertRedirect();
        $this->actingAs($user)->post(route('invoices.convert', $proforma))->assertSessionHas('error', 'This proforma was already converted.');
        $this->assertSame(1, Invoice::where('converted_from_id', $proforma->id)->count());
    }

    public function test_error_pages_render(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/invoices/999999')->assertNotFound()->assertSee('Page not found');
        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found');
    }

    public function test_forwarded_client_ip_counts_only_behind_a_trusted_proxy(): void
    {
        Route::get('/_test/client-ip', fn (Request $request) => $request->ip());
        $forwarded = ['X-Forwarded-For' => '203.0.113.9'];

        // Unset: a spoofed header must not change the IP the login throttle uses.
        $this->get('/_test/client-ip', $forwarded)->assertContent('127.0.0.1');

        config(['trustedproxy.proxies' => '10.0.0.1, 127.0.0.1']);
        $this->get('/_test/client-ip', $forwarded)->assertContent('203.0.113.9');

        config(['trustedproxy.proxies' => '10.0.0.1']);
        $this->get('/_test/client-ip', $forwarded)->assertContent('127.0.0.1');

        config(['trustedproxy.proxies' => '*']);
        $this->get('/_test/client-ip', $forwarded)->assertContent('203.0.113.9');
    }

    public function test_password_change_requires_strong_enough_password(): void
    {
        $user = $this->user();
        $this->actingAs($user)->put(route('account.update'), [
            'name' => 'A', 'email' => $user->email, 'current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
