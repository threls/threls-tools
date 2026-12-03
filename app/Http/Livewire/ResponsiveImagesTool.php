<?php

namespace App\Http\Livewire;

use App\Models\ResponsiveImage;
use App\Rules\Recaptcha;
use Auth;
use Illuminate\Support\Facades\File;
use Livewire\Component;
use Livewire\WithFileUploads;
use Str;
use ZipArchive;

class ResponsiveImagesTool extends Component
{
    use WithFileUploads;

    public $image;

    public $recaptcha_token;

    // The page is public, so only the raster images the tool resizes are accepted. `image` and
    // `mimes` check the file's contents and refuse .php/.phtml/.phar names.
    public const IMAGE_RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:12288'];

    public function updatedImage()
    {
        $this->validate(['image' => self::IMAGE_RULES]);
    }

    public function generateResponsiveImages($recaptchaToken = null)
    {
        $this->recaptcha_token = $recaptchaToken;

        // Validate again before saving: a failed check in updatedImage() leaves the file in $image.
        $this->validate(['image' => self::IMAGE_RULES] + Recaptcha::rules('responsive_images'));

        $responsive = new ResponsiveImage();
        $responsive->save();

        $media = $responsive->addMedia($this->image)->withResponsiveImages()->toMediaCollection();

        $publicPath = storage_path("app/public/$media->uuid");
        File::put(
            "{$publicPath}/img.html",
            view('components.responsive-image', ['media' => $responsive->getFirstMedia()])->render()
        );

        $zip = new ZipArchive;

        $uuid = Str::uuid();
        $fileName = "app/public/responsive-images/{$uuid}.zip";
        if (! File::exists(storage_path('app/public/responsive-images'))) {
            File::makeDirectory(storage_path('app/public/responsive-images'));
        }
        if ($zip->open(storage_path($fileName), ZipArchive::CREATE) === true) {

            $files = File::allFiles($publicPath);

            foreach ($files as $key => $value) {
                $relativeNameInZipFile = basename($value);
                $zip->addFile($value, $relativeNameInZipFile);
            }

            $zip->close();
        }

        return response()->download(storage_path($fileName));
    }

    public function render()
    {
        return view('livewire.responsive-images-tool');
    }
}
