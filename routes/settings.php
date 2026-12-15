<?php

use App\Http\Controllers\Account\DeviceSessionsController;
use App\Http\Controllers\Settings\AccountSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('settings', function (\Illuminate\Http\Request $request) {
        $user = $request->user();

        if ($user?->isCustomer() && $user->hasVerifiedEmail()) {
            return redirect()->to(route('dashboard').'#account-settings');
        }

        return redirect()->route('profile.edit');
    })->name('settings.index');

    Route::get('settings/profile', [AccountSettingsController::class, 'editProfile'])->name('profile.edit');
    Route::post('settings/profile', [AccountSettingsController::class, 'updateProfile'])->name('profile.update');
    Route::delete('settings/profile', [AccountSettingsController::class, 'destroyAccount'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/appearance', [AccountSettingsController::class, 'editAppearance'])->name('appearance.edit');
    Route::patch('settings/appearance', [AccountSettingsController::class, 'updateAppearance'])->name('appearance.update');

    Route::get('settings/notifications', [AccountSettingsController::class, 'editNotifications'])->name('notifications.edit');
    Route::patch('settings/notifications', [AccountSettingsController::class, 'updateNotifications'])->name('notifications.update');

    Route::get('settings/devices', [DeviceSessionsController::class, 'index'])->name('devices.index');
    Route::delete('settings/devices/others', [DeviceSessionsController::class, 'revokeOthers'])->name('devices.revoke-others');
    Route::delete('settings/devices', [DeviceSessionsController::class, 'revokeAll'])->name('devices.revoke-all');
    Route::delete('settings/devices/{deviceSession}', [DeviceSessionsController::class, 'revoke'])->whereNumber('deviceSession')->name('devices.revoke');

    Route::get('settings/security', [AccountSettingsController::class, 'editSecurity'])
        ->middleware(['password.confirm'])
        ->name('security.edit');
    Route::put('settings/security/password', [AccountSettingsController::class, 'updatePassword'])
        ->middleware(['password.confirm'])
        ->name('security.password.update');
    Route::post('settings/security/two-factor', [AccountSettingsController::class, 'enableTwoFactor'])
        ->middleware(['password.confirm'])
        ->name('security.two-factor.enable');
    Route::post('settings/security/two-factor/confirm', [AccountSettingsController::class, 'confirmTwoFactor'])
        ->middleware(['password.confirm'])
        ->name('security.two-factor.confirm');
    Route::delete('settings/security/two-factor', [AccountSettingsController::class, 'disableTwoFactor'])
        ->middleware(['password.confirm'])
        ->name('security.two-factor.disable');
    Route::post('settings/security/two-factor/recovery-codes', [AccountSettingsController::class, 'regenerateRecoveryCodes'])
        ->middleware(['password.confirm'])
        ->name('security.two-factor.recovery-codes');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
