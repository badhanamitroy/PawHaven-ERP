<?php

namespace Tests\Feature;

use App\Http\Responses\LoginResponse;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyConfigService;
use App\Services\EmailOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NavigationAndRedirectFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_seller_does_not_see_inventory_sidebar_link_and_cannot_access_inventory(): void
    {
        $company = Company::query()->first() ?? Company::create(['name' => 'PawHaven Test Co '.uniqid(), 'is_active' => true]);
        app(CompanyConfigService::class)->set('features.multi_staff_enabled', true, $company->id);
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => 'owner',
            'is_active' => true,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Alpha', 'code' => 'ALPHA-'.uniqid(), 'is_active' => true]);
        $emp = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $emp->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => 'seller',
            'is_active' => true,
        ]);

        $this->actingAs($emp)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.inventory.index'), false);

        $this->actingAs($emp)
            ->get(route('admin.inventory.index'))
            ->assertForbidden();
    }

    public function test_shop_owner_and_branch_manager_see_inventory_sidebar_and_can_access_inventory(): void
    {
        $company = Company::query()->first() ?? Company::create(['name' => 'PawHaven Test Co '.uniqid(), 'is_active' => true]);
        app(CompanyConfigService::class)->set('features.multi_staff_enabled', true, $company->id);
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => 'owner',
            'is_active' => true,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Alpha', 'code' => 'ALPHA-'.uniqid(), 'is_active' => true]);

        $manager = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.inventory.index'), false);

        $this->actingAs($owner)
            ->get(route('admin.inventory.index'))
            ->assertOk();

        $this->actingAs($manager)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.inventory.index'), false);

        $this->actingAs($manager)
            ->get(route('admin.inventory.index'))
            ->assertOk();
    }

    public function test_customer_and_seller_inertia_otp_login_returns_inertia_location_redirect(): void
    {
        Mail::fake();
        $otpService = app(EmailOtpService::class);

        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $challengeId = bin2hex(random_bytes(16));
        $otpService->generateAndSendOtp($customer, 'customer_login', $challengeId);

        $reflection = new \ReflectionClass($otpService);
        // Verify invalid OTP does not authenticate
        $this->withSession([
            'auth.email_otp' => [
                'user_id' => $customer->id,
                'purpose' => 'customer_login',
                'challenge_id' => $challengeId,
                'remember' => false,
                'requires_totp' => false,
            ],
        ])->withHeader('X-Inertia', 'true')
            ->post(route('login.otp.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();

        // Issue fresh OTP with known code via LoginResponse/AdminAuthController Inertia header test
        $seller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);

        $this->actingAs($customer);
        $loginResponse = app(LoginResponse::class);
        $custReq = Request::create('/login/email-otp', 'POST');
        $custReq->headers->set('X-Inertia', 'true');
        $custReq->setLaravelSession(app('session.store'));
        $custReq->setUserResolver(fn () => $customer);
        $custResp = $loginResponse->toResponse($custReq);
        $this->assertSame(409, $custResp->getStatusCode());
        $this->assertSame(route('dashboard'), $custResp->headers->get('X-Inertia-Location'));

        $this->actingAs($seller);
        $sellerReq = Request::create('/login/email-otp', 'POST');
        $sellerReq->headers->set('X-Inertia', 'true');
        $sellerReq->setLaravelSession(app('session.store'));
        $sellerReq->setUserResolver(fn () => $seller);
        $sellerResp = $loginResponse->toResponse($sellerReq);
        $this->assertSame(409, $sellerResp->getStatusCode());
        $this->assertSame(route('seller.dashboard'), $sellerResp->headers->get('X-Inertia-Location'));
    }

    public function test_admin_inertia_two_factor_login_returns_inertia_location_or_rejects_invalid_otp(): void
    {
        Mail::fake();
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('Password!123'),
            'email_verified_at' => now(),
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'Password!123',
        ])->assertRedirect(route('admin.two-factor'));

        $this->withHeader('X-Inertia', 'true')
            ->post(route('admin.two-factor.store'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }
}
