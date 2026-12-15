<?php

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Profile settings')] class extends Component
{
    use ProfileValidationRules;
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $city = '';

    public string $bio = '';

    public mixed $photo = null;

    public bool $removePhoto = false;

    public string $savedName = '';

    public string $savedEmail = '';

    public string $savedPhone = '';

    public string $savedCity = '';

    public string $savedBio = '';

    public bool $hasSavedPhoto = false;

    public function mount(): void
    {
        $user = Auth::user();

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->phone = (string) ($user->phone ?? '');
        $this->city = (string) ($user->city ?? '');
        $this->bio = (string) ($user->bio ?? '');

        $this->syncSavedSnapshot();
    }

    public function updatedPhoto(): void
    {
        $this->removePhoto = false;
        $this->validate([
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
    }

    public function removeSelectedPhoto(): void
    {
        $this->photo = null;
        $this->removePhoto = true;
    }

    public function discardChanges(): void
    {
        $this->name = $this->savedName;
        $this->email = $this->savedEmail;
        $this->phone = $this->savedPhone;
        $this->city = $this->savedCity;
        $this->bio = $this->savedBio;
        $this->photo = null;
        $this->removePhoto = false;
        $this->resetValidation();
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $rules = array_merge($this->profileRules($user->id), [
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $validated = $this->validate($rules);

        $user->fill([
            'name' => trim((string) $validated['name']),
            'email' => trim((string) $validated['email']),
            'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
            'city' => filled($validated['city'] ?? null) ? trim((string) $validated['city']) : null,
            'bio' => filled($validated['bio'] ?? null) ? trim((string) $validated['bio']) : null,
        ]);

        if ($this->photo instanceof UploadedFile) {
            $newPath = $this->photo->store('avatars', 'public');
            if (is_string($newPath) && $newPath !== '') {
                if (is_string($user->avatar_path) && $user->avatar_path !== '') {
                    Storage::disk('public')->delete($user->avatar_path);
                }
                $user->avatar_path = $newPath;
            }
        } elseif ($this->removePhoto) {
            if (is_string($user->avatar_path) && $user->avatar_path !== '') {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $user->avatar_path = null;
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->phone = (string) ($user->phone ?? '');
        $this->city = (string) ($user->city ?? '');
        $this->bio = (string) ($user->bio ?? '');
        $this->photo = null;
        $this->removePhoto = false;

        $this->syncSavedSnapshot();

        $this->dispatch('profile-updated', name: $user->name, avatarUrl: $user->avatarUrl(), initials: $user->initials());
        $this->dispatch('pawhaven-toast', message: __('Profile saved'));
    }

    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
        $this->dispatch('pawhaven-toast', message: __('Verification link sent'));
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        $user = Auth::user();

        return $user instanceof MustVerifyEmail
            && $user->hasVerifiedEmail()
            && ! $user->isAdmin()
            && ! $user->isStaff();
    }

    #[Computed]
    public function previewAvatarUrl(): ?string
    {
        if ($this->photo instanceof UploadedFile) {
            try {
                return $this->photo->temporaryUrl();
            } catch (Throwable) {
                return null;
            }
        }

        if ($this->removePhoto) {
            return null;
        }

        return Auth::user()->avatarUrl();
    }

    private function syncSavedSnapshot(): void
    {
        $user = Auth::user();

        $this->savedName = $this->name;
        $this->savedEmail = $this->email;
        $this->savedPhone = $this->phone;
        $this->savedCity = $this->city;
        $this->savedBio = $this->bio;
        $this->hasSavedPhoto = is_string($user->avatar_path) && $user->avatar_path !== '';
    }
}; ?>

<section class="mx-auto w-full max-w-5xl">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Your name, photo and contact details shown to sellers and shelters.')">
        <form
            wire:submit="updateProfileInformation"
            class="cp-card cp-blk"
            novalidate
            data-has-photo="{{ $this->previewAvatarUrl !== null ? '1' : '0' }}"
            x-data="{
                get nameVal() { return $wire.name ?? ''; },
                get emailVal() { return $wire.email ?? ''; },
                get phoneVal() { return $wire.phone ?? ''; },
                get cityVal() { return $wire.city ?? ''; },
                get bioVal() { return $wire.bio ?? ''; },
                get hasPhoto() { return $el.dataset.hasPhoto === '1'; },
                get completeness() {
                    const fields = [
                        this.nameVal.trim(),
                        this.emailVal.trim(),
                        this.phoneVal.trim(),
                        this.cityVal.trim(),
                        this.bioVal.trim(),
                        this.hasPhoto ? 'yes' : '',
                    ];
                    const filledCount = fields.filter(Boolean).length;
                    return Math.round((filledCount / fields.length) * 100);
                },
                get missingText() {
                    const miss = [];
                    if (!this.hasPhoto) miss.push('a photo');
                    if (!this.phoneVal.trim()) miss.push('your phone number');
                    if (!this.cityVal.trim()) miss.push('your city');
                    if (!this.bioVal.trim()) miss.push('a short bio');
                    return miss.length ? 'Add ' + miss.join(', ') + ' to complete your profile.' : 'Your profile is complete.';
                },
                get isDirty() {
                    return this.nameVal !== ($wire.savedName ?? '')
                        || this.emailVal !== ($wire.savedEmail ?? '')
                        || this.phoneVal !== ($wire.savedPhone ?? '')
                        || this.cityVal !== ($wire.savedCity ?? '')
                        || this.bioVal !== ($wire.savedBio ?? '')
                        || Boolean($wire.removePhoto)
                        || Boolean($wire.photo);
                }
            }"
        >
            <h2>{{ __('Profile') }}</h2>
            <p class="cp-sub">{{ __('Your name, photo and contact details shown to sellers and shelters.') }}</p>

            {{-- Avatar Row --}}
            <div class="mb-[22px] flex flex-wrap items-center gap-[18px]">
                <div class="cp-bigav">
                    @if ($this->previewAvatarUrl)
                        <img src="{{ $this->previewAvatarUrl }}" alt="{{ $name }}">
                    @else
                        <span>{{ auth()->user()->initials() }}</span>
                    @endif
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="cp-up">
                            <span>{{ __('Upload photo') }}</span>
                            <input type="file" wire:model="photo" accept="image/png,image/jpeg,image/webp">
                        </label>
                        <button
                            type="button"
                            class="cp-tx"
                            wire:click="removeSelectedPhoto"
                            @if (! $this->previewAvatarUrl) disabled style="opacity:.45;cursor:not-allowed" @endif
                        >
                            {{ __('Remove') }}
                        </button>
                    </div>
                    <div class="cp-hint">{{ __('JPG, PNG or WebP, max 2 MB.') }}</div>
                    <div wire:loading wire:target="photo" class="cp-hint text-[var(--cp-green-ink)]">
                        {{ __('Uploading photo preview...') }}
                    </div>
                    @error('photo')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Profile Completeness Meter --}}
            <div class="mb-[22px] rounded-[10px] bg-[var(--cp-surface-2)] px-4 py-3.5">
                <div class="mb-2 flex justify-between text-[13px] font-semibold text-[var(--cp-ink)]">
                    <span>{{ __('Profile completeness') }}</span>
                    <span x-text="completeness + '%'">0%</span>
                </div>
                <div class="cp-bar">
                    <i :style="'width:' + completeness + '%'"></i>
                </div>
                <div class="cp-hint" x-text="missingText"></div>
            </div>

            {{-- 2-Column Field Grid --}}
            <div class="cp-g2">
                <div>
                    <label class="cp-lbl" for="profile-name">
                        <span>{{ __('Full name') }}</span>
                        <span style="color:#B42318" aria-hidden="true">*</span>
                    </label>
                    <input
                        id="profile-name"
                        type="text"
                        wire:model="name"
                        required
                        autofocus
                        autocomplete="name"
                        class="cp-inp"
                        @error('name') aria-invalid="true" @enderror
                    >
                    @error('name')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <label class="cp-lbl" for="profile-email">
                        <span>{{ __('Email address') }}</span>
                        @if ($this->hasUnverifiedEmail)
                            <span class="cp-unver">{{ __('Unverified') }}</span>
                        @else
                            <span class="cp-ver">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m5 12 5 5 9-10"/>
                                </svg>
                                {{ __('Verified') }}
                            </span>
                        @endif
                    </label>
                    <input
                        id="profile-email"
                        type="email"
                        wire:model="email"
                        required
                        autocomplete="email"
                        class="cp-inp"
                        @error('email') aria-invalid="true" @enderror
                    >
                    @error('email')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <label class="cp-lbl" for="profile-phone">{{ __('Phone number') }}</label>
                    <input
                        id="profile-phone"
                        type="tel"
                        wire:model="phone"
                        placeholder="+880 1XXX-XXXXXX"
                        autocomplete="tel"
                        class="cp-inp"
                        @error('phone') aria-invalid="true" @enderror
                    >
                    @error('phone')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <label class="cp-lbl" for="profile-city">{{ __('City / area') }}</label>
                    <input
                        id="profile-city"
                        type="text"
                        wire:model="city"
                        placeholder="{{ __('e.g. Chattogram') }}"
                        autocomplete="address-level2"
                        class="cp-inp"
                        @error('city') aria-invalid="true" @enderror
                    >
                    @error('city')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Bio --}}
            <div class="mt-4">
                <label class="cp-lbl" for="profile-bio">{{ __('About me') }}</label>
                <textarea
                    id="profile-bio"
                    wire:model="bio"
                    maxlength="200"
                    placeholder="{{ __('Tell sellers and shelters a little about your home and the pets you love.') }}"
                    class="cp-inp"
                    @error('bio') aria-invalid="true" @enderror
                ></textarea>
                <div class="cp-hint"><span x-text="bioVal.length">0</span> / 200</div>
                @error('bio')
                    <div class="cp-err" role="alert">{{ $message }}</div>
                @enderror
            </div>

            @if ($this->hasUnverifiedEmail)
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200">
                    <span>{{ __('Your email address is unverified.') }}</span>
                    <button
                        type="button"
                        wire:click.prevent="resendVerificationNotification"
                        class="ml-1 font-semibold underline cursor-pointer"
                    >
                        {{ __('Click here to re-send the verification email.') }}
                    </button>
                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-1.5 font-semibold text-emerald-700 dark:text-emerald-300">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif

            <div class="cp-hint mt-3.5">
                {{ __('Changing your email requires you to verify the new address again.') }}
            </div>

            <div class="cp-sv mt-4">
                <span
                    class="mr-auto text-[13px] text-[var(--cp-muted)]"
                    x-text="isDirty ? '{{ __('Unsaved changes') }}' : ''"
                ></span>
                <button
                    type="button"
                    class="cp-btn"
                    wire:click="discardChanges"
                    :disabled="!isDirty"
                >
                    {{ __('Discard') }}
                </button>
                <button
                    type="submit"
                    class="cp-btn cp-btn-primary"
                    data-test="update-profile-button"
                    wire:loading.attr="disabled"
                >
                    <span wire:loading.remove wire:target="updateProfileInformation">{{ __('Save changes') }}</span>
                    <span wire:loading wire:target="updateProfileInformation">{{ __('Saving...') }}</span>
                </button>
            </div>
        </form>

        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif
    </x-pages::settings.layout>
</section>
