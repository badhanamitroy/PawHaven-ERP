<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateWithoutLegacyRecaller;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\RedirectIfTwoFactorAuthenticatable;
use App\Actions\Fortify\RejectPrivilegedFortifyLogin;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            LoginResponse::class,
            \App\Http\Responses\LoginResponse::class
        );

        $this->app->singleton(
            LogoutResponse::class,
            \App\Http\Responses\LogoutResponse::class
        );

        $this->app->singleton(
            RegisterResponse::class,
            \App\Http\Responses\RegisterResponse::class
        );

        $this->app->singleton(
            TwoFactorLoginResponse::class,
            \App\Http\Responses\TwoFactorLoginResponse::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Passkeys::authorizeLoginUsing(static fn ($request, $user, $passkey): bool => false);

        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::authenticateThrough(fn (): array => [
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            CanonicalizeUsername::class,
            RejectPrivilegedFortifyLogin::class,
            RedirectIfTwoFactorAuthenticatable::class,
            AuthenticateWithoutLegacyRecaller::class,
            PrepareAuthenticatedSession::class,
        ]);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('Auth/Login', [
            'canRegister' => \Laravel\Fortify\Features::enabled(\Laravel\Fortify\Features::registration()),
            'canResetPassword' => \Laravel\Fortify\Features::enabled(\Laravel\Fortify\Features::resetPasswords()),
            'roleHint' => $request->query('role'),
            'meta' => ['title' => 'Sign in'],
        ]));
        Fortify::verifyEmailView(fn () => Inertia::render('Auth/VerifyEmail', [
            'meta' => ['title' => 'Verify email'],
        ]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactorChallenge', [
            'meta' => ['title' => 'Two-factor authentication'],
        ]));
        Fortify::confirmPasswordView(fn () => Inertia::render('Auth/ConfirmPassword', [
            'canConfirmWithPasskey' => \Laravel\Fortify\Features::canManagePasskeys(),
            'passkeyConfirmOptionsUrl' => route('passkey.confirm-options'),
            'passkeyConfirmUrl' => route('passkey.confirm'),
            'meta' => ['title' => 'Confirm password'],
        ]));
        Fortify::registerView(fn () => Inertia::render('Auth/Register', [
            'onlineCustomerRegistrationEnabled' => (bool) app(\App\Services\CompanyConfigService::class)->get('features.online_customer_enabled', true),
            'meta' => ['title' => 'Create account'],
        ]));
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('Auth/ResetPassword', [
            'token' => (string) $request->route('token'),
            'email' => $request->string('email')->toString(),
            'meta' => ['title' => 'Reset password'],
        ]));
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('Auth/ForgotPassword', [
            'meta' => ['title' => 'Forgot password'],
        ]));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
