<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Services\EmailOtpService;
use App\Services\BusinessAccessService;
use App\Services\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InvitationRegistrationController extends Controller
{
    public function __construct(
        protected InvitationService $invitationService,
        protected EmailOtpService $otpService
    ) {}

    public function show(string $token): InertiaResponse
    {
        $invitation = $this->invitationService->findByRawToken($token);

        if (! $invitation) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'not_found',
                'meta' => ['title' => 'Invalid invitation'],
            ]);
        }

        if ($invitation->isRevoked()) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'revoked',
                'meta' => ['title' => 'Invitation revoked'],
            ]);
        }

        if ($invitation->isAccepted()) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'accepted',
                'meta' => ['title' => 'Invitation accepted'],
            ]);
        }

        if ($invitation->isExpired()) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'expired',
                'meta' => ['title' => 'Invitation expired'],
            ]);
        }

        try {
            $company = app(BusinessAccessService::class)->installationCompany((int) $invitation->company_id);
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'company_unavailable',
                'meta' => ['title' => 'Invitation unavailable'],
            ]);
        }

        if (! $company->is_active) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'company_unavailable',
                'meta' => ['title' => 'Invitation unavailable'],
            ]);
        }

        if ($this->invitationService->hasExistingAccount($invitation->email)) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'user_exists',
                'meta' => ['title' => 'Account already exists'],
            ]);
        }

        if ($invitation->isBranchManager()) {
            $branch = $invitation->branch;

            if (! $branch || ! $branch->is_active || (int) $branch->company_id !== (int) $invitation->company_id) {
                return Inertia::render('Auth/InvitationInvalid', [
                    'reason' => 'branch_unavailable',
                    'meta' => ['title' => 'Invitation unavailable'],
                ]);
            }
        }

        if ($invitation->isSeller() && ! (bool) app(\App\Services\CompanyConfigService::class)->get('features.marketplace_seller_enabled', true, (int) $company->id)) {
            return Inertia::render('Auth/InvitationInvalid', [
                'reason' => 'channel_disabled',
                'meta' => ['title' => 'Invitation unavailable'],
            ]);
        }

        return Inertia::render('Auth/InvitationRegister', [
            'token' => $token,
            'invitation' => [
                'email' => $invitation->email,
                'role' => $invitation->role,
                'company_name' => $company->name,
                'branch_name' => $invitation->branch?->name,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
            'submitUrl' => route('invitations.complete', ['token' => $token]),
            'meta' => ['title' => 'Accept invitation'],
        ]);
    }

    public function complete(AcceptInvitationRequest $request, string $token): RedirectResponse
    {
        $invitation = $this->invitationService->findByRawToken($token);

        if (! $invitation || ! $invitation->isPending()) {
            return redirect()->route('invitations.register', ['token' => $token]);
        }

        if ($this->invitationService->hasExistingAccount($invitation->email)) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email address already exists.',
            ]);
        }

        $validated = $request->validated();
        $user = $this->invitationService->acceptInvitation(
            $invitation,
            $token,
            [
                'name' => (string) $validated['name'],
                'password' => (string) $validated['password'],
            ]
        );

        $purpose = $user->isSeller() ? 'seller_login' : 'admin_login';
        $challengeId = bin2hex(random_bytes(32));

        $request->session()->regenerate();
        $request->session()->put('auth.email_otp', [
            'user_id' => $user->getKey(),
            'purpose' => $purpose,
            'challenge_id' => $challengeId,
            'remember' => false,
            'requires_totp' => false,
        ]);

        $otpResult = $this->otpService->generateAndSendOtp($user, $purpose, $challengeId);

        if (! $otpResult['success']) {
            $request->session()->forget('auth.email_otp');
            $fallbackLogin = $user->isSeller() ? route('login', ['role' => 'seller']) : route('admin.login');

            return redirect($fallbackLogin)->withErrors(['email' => $otpResult['message']]);
        }

        return redirect()->route($user->isSeller() ? 'login.otp.show' : 'admin.two-factor');
    }
}
