<x-jet-form-section submit="generateResponsiveImages">
    <x-slot name="title">
        {{ __('Responsive Images') }}
    </x-slot>

    <x-slot name="description">
        <p class="mt-4">Since users of your website may be using a variety of devices which differ widely. Websites are
            viewable on
            different screen sizes and resolutions. Usually, what we did was to load the same image on all
            the devices.
        </p>
        <p class="mt-4">A better solution is to serve different images to different visitors. We want to serve a
            high-resolution
            image to the visitors using a 4K 32" monitor but ideally we search a much smaller image to users using a 5"
            mobile device.</p>

        <p class="mt-4">Behind the hood, this tool is using <a
                href="https://spatie.be/docs/laravel-medialibrary/v9/introduction" class="underline" target="_blank">this amazing
                package</a> by Spatie</p>
    </x-slot>

    <x-slot name="form">
        <div x-data="{photoName: null, photoPreview: null}" class="col-span-6 sm:col-span-4">
            <!-- Profile Photo File Input -->

            <input type="file" class="hidden"
                   wire:model="image"
                   x-ref="photo"
                   x-on:change="
                                    photoName = $refs.photo.files[0].name;
                                    const reader = new FileReader();
                                    reader.onload = (e) => {
                                        photoPreview = e.target.result;
                                    };
                                    reader.readAsDataURL($refs.photo.files[0]);
                            "/>


            <div class="mt-2" x-show="photoPreview" style="display: none;">
                    <span class="block rounded-full w-20 h-20 bg-cover bg-no-repeat bg-center"
                          x-bind:style="'background-image: url(\'' + photoPreview + '\');'">
                    </span>
            </div>

            <x-jet-secondary-button class="mt-2 mr-2" type="button" x-on:click.prevent="$refs.photo.click()">
                {{ __('Select A New Image') }}
            </x-jet-secondary-button>

            @error('image') <span class="error">{{ $message }}</span> @enderror

            <x-jet-input-error for="image" class="mt-2"/>
            <x-jet-input-error for="recaptcha_token" class="mt-2"/>
        </div>

        {{-- reCAPTCHA v3: loads Google's script only when a site key is configured; no challenge is shown. --}}
        <script>
            window.threlsRecaptchaToken = function (siteKey, action) {
                return new Promise(function (resolve, reject) {
                    if (! siteKey) {
                        return resolve(null);
                    }

                    var run = function () {
                        // Some privacy extensions let the script load but stub out grecaptcha; reject so
                        // the click still reaches the server (which shows the captcha error).
                        if (! window.grecaptcha || typeof window.grecaptcha.ready !== 'function') {
                            return reject(new Error('reCAPTCHA loaded but grecaptcha is not available'));
                        }

                        window.grecaptcha.ready(function () {
                            window.grecaptcha.execute(siteKey, {action: action}).then(resolve, reject);
                        });
                    };

                    if (window.grecaptcha) {
                        return run();
                    }

                    var script = document.createElement('script');
                    script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
                    script.onload = run;
                    script.onerror = function () { reject(new Error('reCAPTCHA failed to load')); };
                    document.head.appendChild(script);
                });
            };
        </script>


    </x-slot>
    <x-slot name="actions">
        <x-jet-action-message class="mr-3" on="saved">
            {{ __('Saved.') }}
        </x-jet-action-message>

        {{-- Gets a captcha token first, then calls the component; a failed token is sent as null so the
             server shows the captcha error. `busy` also covers the wait for the token, so a double
             click can't generate the images twice. Js::from rather than @js: Blade directives aren't
             compiled inside component attributes, so @js would reach the browser as literal text. --}}
        <x-jet-button wire:loading.attr="disabled" wire:target="image,generateResponsiveImages"
                      x-data="{ siteKey: {{ \Illuminate\Support\Js::from(config('services.recaptcha.enabled') ? config('services.recaptcha.site_key') : null) }}, busy: false }"
                      x-bind:disabled="busy"
                      x-on:click.prevent="
                          if (busy) return;
                          busy = true;
                          window.threlsRecaptchaToken(siteKey, 'responsive_images')
                              .catch(() => null)
                              .then(token => $wire.generateResponsiveImages(token))
                              .finally(() => busy = false)
                      ">
            {{ __('Save') }}
        </x-jet-button>
    </x-slot>

</x-jet-form-section>
