<?php

namespace Tests\Feature\Adversarial;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

/** Hostile uploads, stored XSS and hostile PDF content. */
class UploadAndOutputTest extends TestCase
{
    use RefreshDatabase;

    private const XSS = '<script>alert(1)</script><img src=x onerror=alert(2)>';

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        // Uploads go to a throwaway public folder, never to the real public/uploads.
        $this->sandbox = storage_path('framework/testing/adversarial-'.uniqid());
        File::ensureDirectoryExists($this->sandbox.'/public/uploads');
        File::copyDirectory(base_path('public/fonts'), $this->sandbox.'/public/fonts');
        $this->app->usePublicPath($this->sandbox.'/public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    private function user(): User
    {
        $this->seed(InvoiceFixtureSeeder::class);

        return User::first();
    }

    /**
     * A real upload, typed by its content like in production. (Laravel's fake files report
     * a MIME type from their name, so they cannot test content sniffing.)
     */
    private function real(string $name, string $bytes): UploadedFile
    {
        $path = $this->sandbox.'/incoming-'.uniqid();
        File::put($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    private function png(string $name, string $append = ''): UploadedFile
    {
        return $this->real($name, $this->pngBytes().$append);
    }

    public function test_hostile_file_names_and_polyglots_are_stored_as_plain_images(): void
    {
        $user = $this->user();
        $files = [
            'shell.php' => $this->png('shell.php'),                                        // real PNG, PHP name
            'polyglot' => $this->png('x.phtml.png', '<?php system($_GET["c"]); ?>'),       // PNG with PHP appended
            'traversal' => $this->png('../../../../evil.png'),
            'backslashes' => $this->png('..\\..\\evil2.png'),
            'htaccess' => $this->png('.htaccess'),
            'jpg name' => $this->png('photo.jpg'),                                          // PNG bytes, JPG name
        ];

        foreach ($files as $case => $file) {
            $before = Media::count();
            $response = $this->actingAs($user)->post(route('media.store'), ['files' => [$file]]);
            if (session('errors')) {
                // Refusing is fine (Laravel refuses PHP-like names), as long as nothing was written.
                $this->assertSame($before, Media::count(), $case);

                continue;
            }
            $response->assertRedirect();
            $media = Media::latest('id')->first();
            // The name is a slug plus random characters, and the extension comes from the content.
            $this->assertMatchesRegularExpression('#^uploads/[a-z0-9-]+-[a-z0-9]{12}\.png$#', $media->path, $case);
            $this->assertFileExists(public_path($media->path));
        }

        $this->assertGreaterThanOrEqual(4, Media::count());
        $this->assertSame(Media::count(), count(File::files(public_path('uploads'))));
        $this->assertFileDoesNotExist($this->sandbox.'/evil.png');
        $this->assertFileDoesNotExist(dirname($this->sandbox).'/evil.png');
    }

    public function test_html_and_svg_disguised_as_images_are_refused(): void
    {
        $user = $this->user();
        $html = $this->real('photo.jpg', '<!DOCTYPE html><html><script>alert(1)</script></html>');
        $svg = $this->real('logo.png', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>');
        $gif = $this->real('anim.png', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;");

        foreach ([$html, $svg, $gif] as $file) {
            $this->actingAs($user)->post(route('media.store'), ['files' => [$file]])->assertSessionHasErrors('files.0');
        }
        $this->assertSame(0, Media::count());
        $this->assertCount(0, File::files(public_path('uploads')));
    }

    public function test_rename_and_delete_never_touch_files_outside_uploads(): void
    {
        $user = $this->user();
        $canary = $this->sandbox.'/canary.png';
        File::put($canary, 'keep me');
        $tampered = Media::create(['path' => 'uploads/../../canary.png', 'original_name' => 'canary.png', 'mime' => 'image/png', 'size' => 7]);

        $this->actingAs($user)->patch(route('media.update', $tampered), ['label' => '../../../../etc/passwd'])->assertSessionHasNoErrors();
        $this->assertSame('uploads/../../canary.png', $tampered->fresh()->path, 'A rename changes the label only.');

        $this->actingAs($user)->delete(route('media.destroy', $tampered))->assertRedirect();
        $this->assertFileExists($canary);
        $this->assertModelMissing($tampered);
    }

    public function test_image_in_use_survives_single_and_bulk_delete(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post(route('media.store'), ['files' => [$this->png('logo.png')]]);
        $media = Media::first();
        Profile::first()->forceFill(['signature_path' => $media->path])->save();

        $this->actingAs($user)->delete(route('media.destroy', $media))->assertSessionHas('error');
        $this->actingAs($user)->delete(route('media.bulk-destroy'), ['ids' => [$media->id]])->assertSessionHas('error');
        $this->assertModelExists($media);
        $this->assertFileExists(public_path($media->path));
    }

    public function test_business_form_cannot_set_logo_path_directly(): void
    {
        $user = $this->user();
        $business = Profile::first();
        $before = $business->logo_path;

        $this->actingAs($user)->put(route('businesses.update', $business), [
            'name' => $business->name, 'state' => $business->state, 'number_format' => $business->number_format,
            'next_number' => $business->next_number, 'default_template' => 'modern',
            'logo_path' => '../.env', 'signature_path' => '../storage/logs/laravel.log', 'logo_media_id' => 999999,
        ])->assertSessionHasErrors('logo_media_id');

        $this->assertSame($before, $business->fresh()->logo_path);
    }

    public function test_stored_xss_is_escaped_on_every_page(): void
    {
        $user = $this->user();
        $business = Profile::first();
        $business->update(['name' => 'Biz '.self::XSS, 'address' => self::XSS, 'bank_details' => self::XSS, 'jurisdiction' => self::XSS]);
        $client = Client::first();
        $client->update(['name' => 'Client '.self::XSS, 'address' => self::XSS]);
        $invoice = Invoice::where('profile_id', $business->id)->first();
        $invoice->update([
            'seller' => $business->snapshot(), 'buyer' => $client->snapshot(), 'po_number' => self::XSS, 'title' => self::XSS,
            'notes' => self::XSS, 'terms' => self::XSS, 'bank_details' => self::XSS, 'remarks' => self::XSS,
        ]);
        $invoice->items()->first()->update(['description' => '1st '.self::XSS, 'unit' => '<b>u</b>', 'hsn_sac' => '<i>9983</i>']);
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'Proj '.self::XSS, 'description' => self::XSS]);
        TimeEntry::factory()->create(['project_id' => $project->id, 'task' => 'Task '.self::XSS, 'notes' => self::XSS]);
        Media::create(['path' => 'uploads/x.png', 'original_name' => self::XSS.'.png', 'label' => self::XSS, 'mime' => 'image/png', 'size' => 1]);

        foreach ($invoice->fresh()->group() as $doc) {
            foreach (['templates.modern', 'templates.classic'] as $template) {
                $doc->update(['template' => str_replace('templates.', '', $template)]);
                $this->assertEscaped($this->actingAs($user)->get(route('invoices.preview', $doc))->getContent(), 'preview '.$template);
            }
        }
        $pages = [
            route('invoices.show', $invoice), route('invoices.index'), route('invoices.edit', $invoice),
            route('clients.index'), route('clients.show', $client), route('businesses.index'), route('businesses.edit', $business),
            route('dashboard'), route('projects.index'), route('projects.show', $project), route('projects.invoice', $project),
            route('time.index'), route('media.index'), route('media.picker'),
            route('time.weekly', ['from' => now()->subWeek()->toDateString(), 'to' => now()->toDateString()]),
        ];
        foreach ($pages as $url) {
            $response = $this->actingAs($user)->get($url);
            $response->assertOk();
            $this->assertEscaped($response->getContent(), $url);
        }
    }

    private function assertEscaped(string $html, string $where): void
    {
        $this->assertStringNotContainsString('<script>alert(1)', $html, $where);
        $this->assertStringNotContainsString('<img src=x', $html, $where);
        $this->assertStringNotContainsString('<b>u</b>', $html, $where);
    }

    public function test_pdf_ignores_hostile_markup_and_handles_many_pages(): void
    {
        $user = $this->user();
        $invoice = Invoice::where('template', 'modern')->first();
        $hostile = '<img src="file:///C:/Windows/win.ini"><img src="http://169.254.169.254/latest/meta-data/"><link rel="stylesheet" href="../../.env"><?php echo 1; ?>';
        $invoice->update(['notes' => $hostile, 'terms' => str_repeat('Long terms. ', 300)]);
        $invoice->items()->delete();
        $invoice->items()->createMany(collect(range(1, 200))->map(fn ($i) => [
            'sort' => $i, 'description' => "Line $i ₹ — ".$hostile, 'qty' => 1, 'rate' => 100, 'amount' => 100, 'total' => 100,
        ])->all());

        foreach (['modern', 'classic'] as $template) {
            $invoice->update(['template' => $template]);
            $response = $this->actingAs($user)->get(route('invoices.pdf', $invoice));
            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $pdf = $response->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertGreaterThan(3, preg_match_all('#/Type\s*/Page[^s]#', $pdf), "$template: 200 lines need several pages.");
        }
    }
}
