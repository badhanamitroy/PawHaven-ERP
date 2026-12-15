<?php

namespace App\Http\Middleware;

use App\Facades\Settings;
use App\Models\User;
use App\Services\BusinessAccessService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'inertia';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $brandName = (string) Settings::get('brand.name', config('app.name', 'PawHaven'));

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user instanceof User ? $this->serializeUser($user) : null,
            ],
            'brand' => [
                'name' => $brandName,
                'tagline' => (string) Settings::get('brand.tagline', 'Pet Shop & Marketplace'),
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
            ],
            'csrf_token' => csrf_token(),
        ];
    }

    /**
     * Serialize only safe, non-sensitive user identity and role summary props.
     *
     * @return array<string, mixed>
     */
    private function serializeUser(User $user): array
    {
        $accessService = app(BusinessAccessService::class);
        $membership = $accessService->activeMemberships($user)->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'avatar_url' => $user->avatarUrl(),
            'email_verified' => $user->hasVerifiedEmail(),
            'is_admin' => $user->isAdmin(),
            'is_shop_owner' => $user->isShopOwner(),
            'is_staff' => $user->isStaff(),
            'is_seller' => $user->isSeller(),
            'is_customer' => $user->isCustomer(),
            'membership' => $membership ? [
                'role' => $membership->role,
                'branch_id' => $membership->branch_id,
            ] : null,
        ];
    }
}
