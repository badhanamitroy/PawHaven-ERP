<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Models\BusinessMembership;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();

        if ($user->isAdmin() || $user->isStaff()
            || BusinessMembership::query()->where('user_id', $user->getKey())->exists()) {
            $this->addError('account', __('Platform administrator and business employee accounts cannot be self-deleted. Arrange a replacement or access transfer with the installation administrator first.'));

            return;
        }

        if ($user->petListings()->exists()) {
            $this->addError('listings', __('You cannot delete your account while you own pet listings. Resolve or transfer your listings first.'));

            return;
        }

        if ($user->sellerOrders()->exists()) {
            $this->addError('marketplace_orders', __('You cannot delete your account while marketplace orders are assigned to you. Resolve or transfer those orders first.'));

            return;
        }

        tap($user, $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-md">
    <form
        method="POST"
        wire:submit="deleteUser"
        class="space-y-4"
        x-data="{ phrase: '' }"
    >
        <div>
            <h2 class="text-lg font-bold text-[var(--cp-danger)]">
                {{ __('Delete your account?') }}
            </h2>

            <p class="mt-1.5 text-sm leading-relaxed text-[var(--cp-muted)]">
                {{ __('This permanently removes your profile, saved pets, requests and listings. Enter your password and type DELETE to confirm.') }}
            </p>
        </div>

        <div>
            <label class="cp-lbl" for="delete-account-password">{{ __('Password') }}</label>
            <input
                id="delete-account-password"
                wire:model="password"
                type="password"
                autocomplete="current-password"
                class="cp-inp"
            >
            @error('password')
                <div class="cp-err" role="alert">{{ $message }}</div>
            @enderror
        </div>

        <div>
            <label class="cp-lbl" for="delete-account-phrase">
                {{ __('Type DELETE to confirm') }}
            </label>
            <input
                id="delete-account-phrase"
                type="text"
                x-model="phrase"
                autocomplete="off"
                placeholder="DELETE"
                class="cp-inp"
            >
        </div>

        @error('listings')
            <div class="cp-err" role="alert">{{ $message }}</div>
        @enderror

        @error('marketplace_orders')
            <div class="cp-err" role="alert">{{ $message }}</div>
        @enderror

        @error('account')
            <div class="cp-err" role="alert">{{ $message }}</div>
        @enderror

        <div class="flex justify-end gap-2 pt-2">
            <flux:modal.close>
                <button type="button" class="cp-btn">{{ __('Cancel') }}</button>
            </flux:modal.close>

            <button
                type="submit"
                class="cp-btn cp-btn-danger"
                data-test="confirm-delete-user-button"
                x-bind:disabled="phrase.trim() !== 'DELETE'"
            >
                {{ __('Delete account') }}
            </button>
        </div>
    </form>
</flux:modal>
