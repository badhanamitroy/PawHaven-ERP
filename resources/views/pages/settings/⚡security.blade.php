<?php

use App\Concerns\PasswordValidationRules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security settings')] class extends Component
{
    use PasswordValidationRules;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled = false;

    public bool $requiresConfirmation = true;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('pawhaven-toast', message: __('Password updated'));
    }

    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
        $this->dispatch('pawhaven-toast', message: __('Passkey removed'));
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
        $this->dispatch('pawhaven-toast', message: __('Two-factor authentication enabled'));
    }

    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
        $this->dispatch('pawhaven-toast', message: __('Two-factor authentication disabled'));
    }
}; ?>

<section class="mx-auto w-full max-w-5xl">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-pages::settings.layout>
        {{-- Card 1: Change / Update Password --}}
        <form
            method="POST"
            wire:submit="updatePassword"
            class="cp-card cp-blk"
            novalidate
            x-data="{
                get pw() { return $wire.password ?? ''; },
                get score() {
                    const v = this.pw;
                    let s = 0;
                    if (v.length >= 8) s++;
                    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
                    if (/\d/.test(v)) s++;
                    if (/[^A-Za-z0-9]/.test(v) || v.length >= 14) s++;
                    return s;
                },
                get width() {
                    if (!this.pw) return '0%';
                    return ((this.score || 1) * 25) + '%';
                },
                get color() {
                    const cols = ['#C62828', '#E08A00', '#7FA830', '#17603F'];
                    return cols[Math.max(this.score - 1, 0)];
                },
                get label() {
                    if (!this.pw) return '{{ __('At least 8 characters.') }}';
                    const labels = ['{{ __('Too weak') }}', '{{ __('Fair') }}', '{{ __('Good') }}', '{{ __('Strong') }}'];
                    return labels[Math.max(this.score - 1, 0)];
                }
            }"
        >
            <h2>{{ __('Change password') }}</h2>
            <p class="cp-sub">{{ __('Use a long, unique password you do not use elsewhere.') }}</p>

            <div class="max-w-[420px] space-y-4">
                <div>
                    <label class="cp-lbl" for="sec-current-password">{{ __('Current password') }}</label>
                    <input
                        id="sec-current-password"
                        wire:model="current_password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="cp-inp"
                        @error('current_password') aria-invalid="true" @enderror
                    >
                    @error('current_password')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <label class="cp-lbl" for="sec-new-password">{{ __('New password') }}</label>
                    <input
                        id="sec-new-password"
                        wire:model="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                        class="cp-inp"
                        @error('password') aria-invalid="true" @enderror
                    >
                    <div class="cp-str">
                        <i :style="'width:' + width + ';background:' + color"></i>
                    </div>
                    <div class="cp-hint" x-text="label">{{ __('At least 8 characters.') }}</div>
                    @error('password')
                        <div class="cp-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <label class="cp-lbl" for="sec-confirm-password">{{ __('Confirm new password') }}</label>
                    <input
                        id="sec-confirm-password"
                        wire:model="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                        class="cp-inp"
                    >
                </div>

                <div class="pt-1">
                    <button type="submit" class="cp-btn cp-btn-primary" data-test="update-password-button">
                        {{ __('Update password') }}
                    </button>
                </div>
            </div>
        </form>

        {{-- Card 2: Two-Factor Authentication --}}
        @if ($canManageTwoFactor)
            <section class="cp-card cp-blk">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2>{{ __('Two-factor authentication') }}</h2>
                        <p class="cp-sub mb-0">{{ __('Add a second step when you sign in.') }}</p>
                    </div>
                    @if ($twoFactorEnabled)
                        <span class="cp-pill"><i></i>{{ __('Enabled') }}</span>
                    @else
                        <span class="cp-badge cp-badge-done">{{ __('Not enabled') }}</span>
                    @endif
                </div>

                <div class="mt-4 flex flex-col gap-5 text-sm" wire:cloak>
                    @if ($twoFactorEnabled)
                        <div class="cp-row" style="padding-top:0">
                            <div class="flex-1">
                                <b>{{ __('Authenticator app active') }}</b>
                                <span class="s">{{ __('You will be prompted for a secure, random pin during login from your TOTP authenticator app.') }}</span>
                            </div>
                            <button
                                type="button"
                                class="cp-btn cp-btn-danger"
                                wire:click="disable"
                            >
                                {{ __('Disable 2FA') }}
                            </button>
                        </div>

                        <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                    @else
                        <div class="cp-row" style="padding-top:0">
                            <div class="flex-1">
                                <b>{{ __('Two-factor verification') }}</b>
                                <span class="s">{{ __('Require a verification code at sign in using a TOTP authenticator app on your phone.') }}</span>
                            </div>
                            <flux:modal.trigger name="two-factor-setup-modal">
                                <button
                                    type="button"
                                    class="cp-btn cp-btn-primary"
                                    wire:click="$dispatch('start-two-factor-setup')"
                                >
                                    {{ __('Enable 2FA') }}
                                </button>
                            </flux:modal.trigger>
                        </div>

                        <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                    @endif
                </div>
            </section>
        @endif

        {{-- Card 3: Passkeys --}}
        @if ($canManagePasskeys)
            <section class="cp-card cp-blk">
                <h2>{{ __('Passkeys') }}</h2>
                <p class="cp-sub">{{ __('Manage your passkeys for passwordless sign-in') }}</p>

                <div class="flex flex-col gap-5 text-sm" wire:cloak>
                    <div class="overflow-hidden rounded-[10px] border border-[var(--cp-border)]">
                        @forelse ($passkeys as $passkey)
                            <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-[var(--cp-border-soft)]' : '' }}">
                                <div class="flex items-center gap-4">
                                    <div class="cp-av" style="border-radius:10px;width:40px;height:40px">
                                        <flux:icon.key class="size-5" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <p class="font-semibold text-[var(--cp-ink)]">{{ $passkey['name'] }}</p>
                                            @if ($passkey['authenticator'])
                                                <span class="cp-badge cp-badge-done">{{ $passkey['authenticator'] }}</span>
                                            @endif
                                        </div>
                                        <p class="text-xs text-[var(--cp-muted)]">
                                            {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                            @if ($passkey['last_used_at_diff'])
                                                <span class="mx-1 opacity-50">/</span>
                                                {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="cp-rm"
                                    wire:click="confirmDelete({{ $passkey['id'] }})"
                                >
                                    {{ __('Remove') }}
                                </button>
                            </div>
                        @empty
                            <div class="p-8 text-center">
                                <div class="cp-av mx-auto mb-3" style="border-radius:12px;width:48px;height:48px">
                                    <flux:icon.key class="size-6" />
                                </div>
                                <p class="font-semibold text-[var(--cp-ink)]">{{ __('No passkeys yet') }}</p>
                                <p class="mt-1 text-xs text-[var(--cp-muted)]">{{ __('Add a passkey to sign in without a password') }}</p>
                            </div>
                        @endforelse
                    </div>

                    <x-passkey-registration />
                </div>
            </section>
        @endif
    </x-pages::settings.layout>

    <flux:modal
        name="delete-passkey-modal"
        class="max-w-md md:min-w-md"
        @close="closeDeleteModal"
        wire:model="showDeleteModal"
    >
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Remove passkey') }}</flux:heading>
                <flux:text>
                    {{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}
                </flux:text>
            </div>

            <div class="flex justify-end gap-3">
                <flux:button variant="outline" wire:click="closeDeleteModal">
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button variant="danger" wire:click="deletePasskey">
                    {{ __('Remove passkey') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</section>
