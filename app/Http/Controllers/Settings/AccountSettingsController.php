<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Models\BusinessMembership;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class AccountSettingsController extends Controller
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    public function editProfile(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isCustomer() && $user->hasVerifiedEmail()) {
            return redirect()->to(route('dashboard').'#account-settings');
        }

        return Inertia::render('Settings/Profile', [
            'profile' => [
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'phone' => (string) ($user->phone ?? ''),
                'city' => (string) ($user->city ?? ''),
                'bio' => (string) ($user->bio ?? ''),
                'avatar_url' => $user->avatarUrl(),
                'has_saved_photo' => filled($user->avatar_path),
                'must_verify_email' => true,
                'email_verified' => $user->hasVerifiedEmail(),
            ],
            'canDeleteAccount' => ! ($user->isAdmin() || $user->isStaff()
                || BusinessMembership::query()->where('user_id', $user->getKey())->exists()),
            'meta' => [
                'title' => 'Profile settings',
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rules = array_merge($this->profileRules($user->getKey()), [
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['sometimes', 'boolean'],
        ]);

        $validated = $request->validate($rules);

        $user->fill([
            'name' => trim((string) $validated['name']),
            'email' => trim((string) $validated['email']),
            'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
            'city' => filled($validated['city'] ?? null) ? trim((string) $validated['city']) : null,
            'bio' => filled($validated['bio'] ?? null) ? trim((string) $validated['bio']) : null,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $photo = $request->file('photo');
        $removePhoto = $request->boolean('remove_photo');

        if ($photo instanceof UploadedFile) {
            $oldPath = $user->avatar_path;
            $storedPath = $photo->store('avatars', 'public');
            if ($storedPath !== false) {
                $user->avatar_path = $storedPath;
                if ($oldPath && $oldPath !== $storedPath) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
        } elseif ($removePhoto && $user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->avatar_path = null;
        }

        $user->save();

        return back()->with('success', 'Profile saved.');
    }

    public function destroyAccount(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        /** @var User $user */
        $user = $request->user();

        if ($user->isAdmin() || $user->isStaff()
            || BusinessMembership::query()->where('user_id', $user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'account' => __('Platform administrator and business employee accounts cannot be self-deleted. Arrange a replacement or access transfer with the installation administrator first.'),
            ]);
        }

        if ($user->petListings()->exists()) {
            throw ValidationException::withMessages([
                'listings' => __('You cannot delete your account while you own pet listings. Resolve or transfer your listings first.'),
            ]);
        }

        if ($user->sellerOrders()->exists()) {
            throw ValidationException::withMessages([
                'marketplace_orders' => __('You cannot delete your account while marketplace orders are assigned to you. Resolve or transfer those orders first.'),
            ]);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->delete();

        return redirect()->route('home');
    }

    public function editAppearance(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isCustomer()) {
            return redirect()->to(route('dashboard').'#appearance');
        }

        return Inertia::render('Settings/Appearance', [
            'appearance' => $user->resolvedAppearancePreference(),
            'meta' => [
                'title' => 'Appearance settings',
            ],
        ]);
    }

    public function updateAppearance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'appearance' => ['required', 'string', 'in:light,dark,system'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill([
            'appearance_preference' => $validated['appearance'],
        ])->save();

        return back()->with('success', 'Theme preference saved.');
    }

    public function editNotifications(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isCustomer()) {
            return redirect()->to(route('dashboard').'#notifications');
        }

        return Inertia::render('Settings/Notifications', [
            'preferences' => $user->resolvedNotificationPreferences(),
            'meta' => [
                'title' => 'Notification settings',
            ],
        ]);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_updates' => ['required', 'boolean'],
            'adoption_alerts' => ['required', 'boolean'],
            'saved_pet_updates' => ['required', 'boolean'],
            'tips_and_offers' => ['required', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->notification_preferences = [
            'order_updates' => (bool) $validated['order_updates'],
            'adoption_alerts' => (bool) $validated['adoption_alerts'],
            'saved_pet_updates' => (bool) $validated['saved_pet_updates'],
            'tips_and_offers' => (bool) $validated['tips_and_offers'],
        ];
        $user->save();

        return back()->with('success', 'Notification preferences saved.');
    }

    public function editSecurity(
        Request $request,
        DisableTwoFactorAuthentication $disableTwoFactorAuthentication,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $canManageTwoFactor = Features::canManageTwoFactorAuthentication();
        $twoFactorEnabled = false;
        $requiresConfirmation = true;
        $setupData = null;
        $recoveryCodes = [];

        if ($canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication()
                && $user->two_factor_secret !== null
                && $user->two_factor_confirmed_at === null
                && ! $request->session()->get('two_factor_setup_pending', false)) {
                $disableTwoFactorAuthentication($user);
                $user->refresh();
            }

            $twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();
            $requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');

            if (! $twoFactorEnabled && $user->two_factor_secret !== null) {
                $setupData = [
                    'qrCodeSvg' => $user->twoFactorQrCodeSvg(),
                    'manualSetupKey' => decrypt($user->two_factor_secret),
                ];
            }

            if ($twoFactorEnabled && $request->session()->get('show_recovery_codes', false)) {
                try {
                    $recoveryCodes = $user->recoveryCodes();
                } catch (\Throwable) {
                    $recoveryCodes = [];
                }
            }
        }

        $canManagePasskeys = Features::canManagePasskeys();
        $passkeys = [];

        if ($canManagePasskeys) {
            $passkeys = $user->passkeys()
                ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                ->latest()
                ->get()
                ->map(fn ($passkey): array => [
                    'id' => $passkey->id,
                    'name' => $passkey->name,
                    'created_at_diff' => $passkey->created_at?->diffForHumans(),
                    'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
                ])
                ->all();
        }

        return Inertia::render('Settings/Security', [
            'canManageTwoFactor' => $canManageTwoFactor,
            'twoFactorEnabled' => $twoFactorEnabled,
            'requiresConfirmation' => $requiresConfirmation,
            'twoFactorSetup' => $setupData,
            'recoveryCodes' => $recoveryCodes,
            'canManagePasskeys' => $canManagePasskeys,
            'passkeys' => $passkeys,
            'passkeyRoutes' => [
                'options' => route('passkey.registration-options'),
                'store' => route('passkey.store'),
            ],
            'meta' => [
                'title' => 'Security settings',
            ],
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => $this->currentPasswordRules(),
            'password' => $this->passwordRules(),
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update([
            'password' => $validated['password'],
        ]);

        return back()->with('success', 'Password updated.');
    }

    public function enableTwoFactor(
        Request $request,
        EnableTwoFactorAuthentication $enableTwoFactorAuthentication,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $enableTwoFactorAuthentication($user);
        $request->session()->put('two_factor_setup_pending', true);

        return back();
    }

    public function confirmTwoFactor(
        Request $request,
        ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication,
    ): RedirectResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $confirmTwoFactorAuthentication($user, $validated['code']);
        $request->session()->forget('two_factor_setup_pending');
        $request->session()->put('show_recovery_codes', true);

        return back()->with('success', 'Two-factor authentication enabled.');
    }

    public function disableTwoFactor(
        Request $request,
        DisableTwoFactorAuthentication $disableTwoFactorAuthentication,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $disableTwoFactorAuthentication($user);
        $request->session()->forget(['two_factor_setup_pending', 'show_recovery_codes']);

        return back()->with('success', 'Two-factor authentication disabled.');
    }

    public function regenerateRecoveryCodes(
        Request $request,
        GenerateNewRecoveryCodes $generateNewRecoveryCodes,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $generateNewRecoveryCodes($user);
        $request->session()->put('show_recovery_codes', true);

        return back()->with('success', 'New recovery codes generated.');
    }
}
