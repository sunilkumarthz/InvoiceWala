<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    private array $created = [];

    /** @var array<int, string> Files that were in public/uploads before the test. */
    private array $existingUploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->existingUploads = File::glob(public_path('uploads/*'));
    }

    protected function tearDown(): void
    {
        // Remove files written to public/uploads by these tests; files that were already there stay.
        foreach (Media::pluck('path')->merge($this->created) as $path) {
            $file = public_path($path);
            if (str_starts_with($path, 'uploads/') && ! in_array($file, $this->existingUploads, true)) {
                File::delete($file);
            }
        }
        parent::tearDown();
    }

    private function user(): User
    {
        $this->seed(InvoiceFixtureSeeder::class);

        return User::first();
    }

    private function upload(User $user, array $files, array $extra = [])
    {
        return $this->actingAs($user)->post(route('media.store'), ['files' => $files] + $extra);
    }

    public function test_library_page_renders_empty_and_with_images(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get(route('media.index'))->assertOk()->assertSee('Media library');

        $this->upload($user, [UploadedFile::fake()->image('Company Logo.png', 300, 120)])->assertRedirect(route('media.index'));
        $this->actingAs($user)->get(route('media.index'))->assertOk()->assertSee('company-logo', false)->assertSee('300×120');
        $this->actingAs($user)->get(route('media.index', ['show' => 'unused', 'q' => 'logo', 'sort' => 'name']))->assertOk();
        $this->actingAs($user)->get(route('media.index', ['show' => ['x'], 'q' => ['y']]))->assertOk();
    }

    public function test_upload_many_images_and_reject_bad_files(): void
    {
        $user = $this->user();
        $this->upload($user, [
            UploadedFile::fake()->image('a.png', 50, 50),
            UploadedFile::fake()->image('b.jpg', 50, 50),
            UploadedFile::fake()->image('c.webp', 50, 50),
        ])->assertSessionHas('success', '3 images uploaded.');
        $this->assertSame(3, Media::count());
        foreach (Media::all() as $m) {
            $this->assertMatchesRegularExpression('#^uploads/[a-z0-9-]+-[a-z0-9]{12}\.(png|jpg|webp)$#', $m->path);
            $this->assertFileExists(public_path($m->path));
        }

        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->upload($user, [$svg])->assertSessionHasErrors('files.0');
        $php = UploadedFile::fake()->createWithContent('shell.php.png', '<?php system($_GET["c"]);');
        $this->upload($user, [$php])->assertSessionHasErrors('files.0');
        $big = UploadedFile::fake()->image('big.png')->size(3000);
        $this->upload($user, [$big])->assertSessionHasErrors('files.0');
        $this->upload($user, [])->assertSessionHasErrors('files');
        $this->assertSame(3, Media::count());
    }

    public function test_json_upload_and_picker(): void
    {
        $user = $this->user();
        $res = $this->actingAs($user)->postJson(route('media.store'), ['files' => [UploadedFile::fake()->image('stamp.png', 80, 80)]])
            ->assertCreated()->assertJsonPath('data.0.name', 'stamp');
        $this->assertStringContainsString('/uploads/stamp-', $res->json('data.0.url'));

        $this->actingAs($user)->getJson(route('media.picker'))->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($user)->getJson(route('media.picker', ['q' => 'nothing-like-this']))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_rename(): void
    {
        $user = $this->user();
        $this->upload($user, [UploadedFile::fake()->image('x.png')]);
        $m = Media::first();
        $this->actingAs($user)->patch(route('media.update', $m), ['label' => '  Round stamp  '])->assertSessionHasNoErrors();
        $this->assertSame('Round stamp', $m->fresh()->name());
        $this->actingAs($user)->patch(route('media.update', $m), ['label' => ''])->assertSessionHasNoErrors();
        $this->assertSame('x', $m->fresh()->name());
    }

    public function test_image_in_use_cannot_be_deleted(): void
    {
        $user = $this->user();
        $this->upload($user, [UploadedFile::fake()->image('logo.png'), UploadedFile::fake()->image('spare.png')]);
        [$logo, $spare] = Media::orderBy('id')->get()->all();
        $business = Profile::first();
        $business->update(['logo_path' => $logo->path]);

        $this->actingAs($user)->delete(route('media.destroy', $logo))->assertSessionHas('error');
        $this->assertFileExists(public_path($logo->path));
        $this->assertModelExists($logo);

        $this->actingAs($user)->delete(route('media.destroy', $spare))->assertSessionHas('success', 'Image deleted.');
        $this->assertFileDoesNotExist(public_path($spare->path));
        $this->assertModelMissing($spare);
    }

    public function test_bulk_delete_skips_images_in_use(): void
    {
        $user = $this->user();
        $this->upload($user, [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png'), UploadedFile::fake()->image('c.png')]);
        $ids = Media::orderBy('id')->pluck('id')->all();
        Profile::first()->update(['signature_path' => Media::find($ids[0])->path]);

        $this->actingAs($user)->delete(route('media.bulk-destroy'), ['ids' => $ids])
            ->assertSessionHas('error', '2 images deleted. 1 image in use were kept.');
        $this->assertSame([$ids[0]], Media::pluck('id')->all());
    }

    public function test_business_can_pick_logo_from_library_and_upload_adds_to_library(): void
    {
        $user = $this->user();
        $this->upload($user, [UploadedFile::fake()->image('brand.png', 120, 60)]);
        $media = Media::first();
        $business = Profile::first();
        $base = ['name' => $business->name, 'state' => $business->state, 'number_format' => $business->number_format,
            'next_number' => $business->next_number, 'default_template' => 'modern'];

        $this->actingAs($user)->put(route('businesses.update', $business), $base + ['logo_media_id' => $media->id])->assertSessionHasNoErrors();
        $this->assertSame($media->path, $business->fresh()->logo_path);

        // Uploading a signature from the business form puts it in the library too.
        $this->actingAs($user)->put(route('businesses.update', $business), $base + ['signature' => UploadedFile::fake()->image('sig.png', 200, 80)])
            ->assertSessionHasNoErrors();
        $sig = $business->fresh()->signature_path;
        $this->assertTrue(Media::where('path', $sig)->exists());
        $this->assertSame($media->path, $business->fresh()->logo_path, 'logo is kept when only the signature changes');

        // Removing the logo unlinks it but keeps the file in the library.
        $this->actingAs($user)->put(route('businesses.update', $business), $base + ['remove_logo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($business->fresh()->logo_path);
        $this->assertFileExists(public_path($media->path));

        // An unknown library id is refused.
        $this->actingAs($user)->put(route('businesses.update', $business), $base + ['logo_media_id' => 999999])->assertSessionHasErrors('logo_media_id');

        // Rendering an invoice uses the picked image.
        $business->update(['logo_path' => $media->path]);
        $invoice = $business->invoices()->first();
        $this->actingAs($user)->get(route('invoices.preview', $invoice))->assertOk()->assertSee('data:image/png;base64,', false);
    }

    public function test_files_dropped_into_uploads_are_picked_up(): void
    {
        $user = $this->user();
        $name = 'manual-copy-'.uniqid().'.png';
        File::ensureDirectoryExists(public_path('uploads'));
        imagepng(imagecreatetruecolor(10, 10), public_path('uploads/'.$name));
        $this->created[] = 'uploads/'.$name;
        File::put(public_path('uploads/not-an-image-'.uniqid().'.php'), '<?php');

        $this->actingAs($user)->get(route('media.index'))->assertOk();
        $this->assertTrue(Media::where('path', 'uploads/'.$name)->exists());
        $this->assertFalse(Media::where('path', 'like', '%.php')->exists());
        foreach (File::glob(public_path('uploads/not-an-image-*.php')) as $f) {
            File::delete($f);
        }
    }

    public function test_guests_cannot_reach_the_library(): void
    {
        $this->get(route('media.index'))->assertRedirect(route('login'));
        $this->post(route('media.store'))->assertRedirect(route('login'));
        $this->getJson(route('media.picker'))->assertUnauthorized();
    }
}
