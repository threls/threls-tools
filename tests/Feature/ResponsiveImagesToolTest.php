<?php

namespace Tests\Feature;

use App\Http\Livewire\ResponsiveImagesTool;
use App\Models\ResponsiveImage;
use App\Rules\Recaptcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\TestCase;

class ResponsiveImagesToolTest extends TestCase
{
    use RefreshDatabase;

    private array $publicBefore = [];

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('tmp-for-tests');
        config(['services.recaptcha.enabled' => false]);

        // The tool writes real files into storage/app/public; remember what was there so tearDown can
        // remove only what the test created.
        File::ensureDirectoryExists(storage_path('app/public'));
        $this->publicBefore = $this->publicEntries();
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->publicEntries(), $this->publicBefore) as $path) {
            is_dir($path) ? File::deleteDirectory($path) : File::delete($path);
        }

        foreach (glob(storage_path('app/public/responsive-images/*.zip')) ?: [] as $zip) {
            if (! in_array($zip, $this->publicBefore, true)) {
                File::delete($zip);
            }
        }

        array_map(fn (string $path) => @unlink($path), $this->tempFiles);

        parent::tearDown();
    }

    /** @test */
    public function a_real_image_is_turned_into_responsive_images(): void
    {
        Livewire::test(ResponsiveImagesTool::class)
            ->set('image', UploadedFile::fake()->image('photo.jpg', 640, 480))
            ->call('generateResponsiveImages')
            ->assertHasNoErrors();

        $this->assertSame(1, ResponsiveImage::count());
        $this->assertNotEmpty($this->newPublicEntries());
    }

    /**
     * Livewire's test helper only accepts fake uploads, whose type comes from the name; the real-file
     * content checks are in the upload endpoint test below.
     *
     * @test
     * @dataProvider refusedNames
     */
    public function scripts_and_non_raster_files_are_never_saved(string $name, string $bytes): void
    {
        Livewire::test(ResponsiveImagesTool::class)
            ->set('image', UploadedFile::fake()->createWithContent($name, $bytes))
            ->call('generateResponsiveImages')
            ->assertHasErrors('image');

        $this->assertSame(0, ResponsiveImage::count());
        $this->assertEmpty($this->newPublicEntries());
    }

    public function refusedNames(): array
    {
        return [
            'php' => ['shell.php', '<?php system($_GET["c"]);'],
            'html' => ['page.html', '<html><script>alert(1)</script></html>'],
            'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'],
        ];
    }

    /**
     * @test
     * @dataProvider refusedRealFiles
     */
    public function the_temporary_upload_endpoint_refuses_scripts_and_non_raster_files(string $name, string $bytes): void
    {
        $this->post($this->signedUploadUrl(), [
            'files' => [$this->realUpload($name, $bytes)],
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertEmpty(Storage::disk('tmp-for-tests')->allFiles());
    }

    public function refusedRealFiles(): array
    {
        return [
            'php' => ['shell.php', '<?php system($_GET["c"]);'],
            'php renamed to jpg' => ['photo.jpg', '<?php system($_GET["c"]);'],
            'html' => ['page.html', '<html><script>alert(1)</script></html>'],
            'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'],
        ];
    }

    /** @test */
    public function temporary_uploads_stay_on_the_local_disk_whatever_the_default_disk_is(): void
    {
        // Prod sets FILESYSTEM_DRIVER=spaces, a disk this app doesn't define.
        config(['filesystems.default' => 'spaces']);

        $this->assertSame('local', config('livewire.temporary_file_upload.disk'));
        $this->assertFalse(FileUploadConfiguration::isUsingS3());
    }

    /** @test */
    public function the_upload_route_is_throttled(): void
    {
        $middleware = app('router')->getRoutes()->getByName('livewire.upload-file')->gatherMiddleware();

        $this->assertContains('throttle:10,1', $middleware);
    }

    /** @test */
    public function no_captcha_token_is_needed_while_recaptcha_is_switched_off(): void
    {
        Http::fake();

        Livewire::test(ResponsiveImagesTool::class)
            ->set('image', UploadedFile::fake()->image('photo.png', 320, 240))
            ->call('generateResponsiveImages')
            ->assertHasNoErrors();

        $this->assertSame(1, ResponsiveImage::count());
        Http::assertNothingSent();
    }

    /** @test */
    public function a_captcha_token_is_required_while_recaptcha_is_switched_on(): void
    {
        $this->enableRecaptcha();
        Http::fake();

        Livewire::test(ResponsiveImagesTool::class)
            ->set('image', UploadedFile::fake()->image('photo.jpg', 320, 240))
            ->call('generateResponsiveImages')
            ->assertHasErrors('recaptcha_token');

        $this->assertSame(0, ResponsiveImage::count());
        Http::assertNothingSent();
    }

    /** @test */
    public function a_token_google_trusts_lets_the_image_through(): void
    {
        $this->enableRecaptcha();
        Http::fake(['www.google.com/recaptcha/*' => Http::response([
            'success' => true, 'action' => 'responsive_images', 'score' => 0.9,
        ])]);

        Livewire::test(ResponsiveImagesTool::class)
            ->set('image', UploadedFile::fake()->image('photo.jpg', 320, 240))
            ->call('generateResponsiveImages', 'good-token')
            ->assertHasNoErrors();

        $this->assertSame(1, ResponsiveImage::count());
        Http::assertSent(fn ($request) => $request['secret'] === 'test-secret' && $request['response'] === 'good-token');
    }

    /**
     * @test
     * @dataProvider untrustedGoogleResponses
     */
    public function a_token_google_does_not_trust_is_refused(array $googleResponse): void
    {
        $this->enableRecaptcha();
        Http::fake(['www.google.com/recaptcha/*' => Http::response($googleResponse)]);

        Livewire::test(ResponsiveImagesTool::class)
            ->set('image', UploadedFile::fake()->image('photo.jpg', 320, 240))
            ->call('generateResponsiveImages', 'bad-token')
            ->assertHasErrors(['recaptcha_token']);

        $this->assertSame(0, ResponsiveImage::count());
    }

    public function untrustedGoogleResponses(): array
    {
        return [
            'low score' => [['success' => true, 'action' => 'responsive_images', 'score' => 0.1]],
            'token from another form' => [['success' => true, 'action' => 'contact', 'score' => 0.9]],
            'invalid token' => [['success' => false, 'error-codes' => ['invalid-input-response']]],
        ];
    }

    /** @test */
    public function the_image_is_refused_when_google_errors_or_cannot_be_reached(): void
    {
        $this->enableRecaptcha();

        foreach ([
            fn () => Http::fake(['www.google.com/recaptcha/*' => Http::response(null, 500)]),
            fn () => Http::fake(fn () => throw new ConnectionException('timed out')),
        ] as $fake) {
            $fake();

            Livewire::test(ResponsiveImagesTool::class)
                ->set('image', UploadedFile::fake()->image('photo.jpg', 320, 240))
                ->call('generateResponsiveImages', 'any-token')
                ->assertHasErrors(['recaptcha_token']);
        }

        $this->assertSame(0, ResponsiveImage::count());
        $this->assertSame(Recaptcha::MESSAGE, (new Recaptcha('responsive_images'))->message());
    }

    private function enableRecaptcha(): void
    {
        config([
            'services.recaptcha.enabled' => true,
            'services.recaptcha.secret' => 'test-secret',
            'services.recaptcha.min_score' => 0.5,
        ]);
    }

    // Real files, since fakes report their MIME type from the filename rather than the content.
    private function realUpload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $bytes);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    // Livewire 2 checks the full-URL signature (hasValidSignature).
    private function signedUploadUrl(): string
    {
        return URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));
    }

    private function publicEntries(): array
    {
        return array_merge(
            File::directories(storage_path('app/public')),
            File::files(storage_path('app/public')) ? array_map('strval', File::files(storage_path('app/public'))) : [],
        );
    }

    private function newPublicEntries(): array
    {
        return array_values(array_diff($this->publicEntries(), $this->publicBefore));
    }
}
