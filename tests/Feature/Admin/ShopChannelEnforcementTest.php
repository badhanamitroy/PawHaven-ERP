<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\BusinessMembershipService;
use App\Services\CompanyConfigService;
use App\Services\InvitationService;
use App\Services\RecruitmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class ShopChannelEnforcementTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private Company $company;

    private CompanyConfigService $config;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $this->config = app(CompanyConfigService::class);
        $this->owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($this->owner, 'owner');
    }

    public function test_online_customer_registration_is_blocked_when_disabled_and_existing_customers_can_still_login(): void
    {
        $existingCustomer = User::factory()->create([
            'role' => 'customer',
            'email' => 'existing-customer@example.test',
            'email_verified_at' => now(),
        ]);

        $this->config->set('features.online_customer_enabled', false, $this->company->id);

        $this->get(route('register'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('onlineCustomerRegistrationEnabled', false)
            );

        $this->post(route('register.store'), [
            'name' => 'Blocked Customer',
            'email' => 'blocked-customer@example.test',
            'password' => 'StrongPass!123',
            'password_confirmation' => 'StrongPass!123',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'blocked-customer@example.test']);

        Mail::fake();

        $this->post(route('login.store'), [
            'email' => $existingCustomer->email,
            'password' => 'password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login.otp.show'));

        Mail::assertSent(\App\Mail\LoginOtpMail::class);

        $this->config->set('features.online_customer_enabled', true, $this->company->id);

        $this->post(route('register.store'), [
            'name' => 'Allowed Customer',
            'email' => 'allowed-customer@example.test',
            'password' => 'StrongPass!123',
            'password_confirmation' => 'StrongPass!123',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'allowed-customer@example.test', 'role' => 'customer']);
    }

    public function test_marketplace_seller_onboarding_and_listing_creation_are_blocked_when_disabled(): void
    {
        $this->config->set('features.multi_staff_enabled', true, $this->company->id);

        $existingSeller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $issued = app(InvitationService::class)->createInvitation([
            'email' => 'pending-seller@example.test',
            'name' => 'Pending Seller',
            'role' => 'seller',
            'company_id' => $this->company->id,
        ], $this->owner);

        $this->config->set('features.marketplace_seller_enabled', false, $this->company->id);

        $this->assertFalse(Gate::forUser($existingSeller)->allows('create', PetListing::class));

        try {
            app(InvitationService::class)->createInvitation([
                'email' => 'blocked-seller@example.test',
                'name' => 'Blocked Seller',
                'role' => 'seller',
                'company_id' => $this->company->id,
            ], $this->owner);
            $this->fail('Expected ValidationException when marketplace_seller_enabled is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->get(route('invitations.register', $issued['raw_token']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/InvitationInvalid')
                ->where('reason', 'channel_disabled')
            );

        $this->post(route('invitations.complete', $issued['raw_token']), [
            'name' => 'Pending Seller',
            'password' => 'StrongPass!123',
            'password_confirmation' => 'StrongPass!123',
        ])->assertSessionHasErrors('invitation');

        $this->assertDatabaseMissing('users', ['email' => 'pending-seller@example.test']);

        $this->config->set('features.marketplace_seller_enabled', true, $this->company->id);

        $this->assertTrue(Gate::forUser($existingSeller)->allows('create', PetListing::class));

        $this->post(route('invitations.complete', $issued['raw_token']), [
            'name' => 'Pending Seller',
            'password' => 'StrongPass!123',
            'password_confirmation' => 'StrongPass!123',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'pending-seller@example.test', 'role' => 'seller']);
    }

    public function test_employee_seller_assignment_and_recruitment_are_blocked_when_disabled(): void
    {
        $this->config->set('features.multi_staff_enabled', true, $this->company->id);

        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Channel Branch',
            'code' => 'CH-01',
            'address' => '123 Pet Street',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);

        $existingEmployee = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        app(BusinessMembershipService::class)->assign(
            $this->owner,
            $existingEmployee,
            $this->company,
            $branch->id,
            BusinessAccessService::EMPLOYEE_SELLER
        );

        $candidate = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $posting = app(RecruitmentService::class)->createPosting($this->owner, [
            'title' => 'Sales Associate',
            'position_type' => BusinessAccessService::EMPLOYEE_SELLER,
            'branch_ids' => [$branch->id],
            'summary' => 'Retail sales associate',
            'description' => 'Full retail sales associate description',
            'responsibilities' => 'Assist customers in store',
            'requirements' => 'Friendly attitude',
            'employment_type' => 'full_time',
            'status' => 'open',
        ]);
        $application = JobApplication::create([
            'job_posting_id' => $posting->id,
            'preferred_branch_id' => $branch->id,
            'full_name' => $candidate->name,
            'email' => $candidate->email,
            'phone' => '01700000001',
            'motivation' => 'Ready to work',
            'status' => 'selected',
            'submitted_at' => now(),
        ]);

        $this->config->set('features.employee_seller_enabled', false, $this->company->id);

        // Existing employee seller keeps sales desk access.
        $this->actingAs($existingEmployee)->get(route('admin.sales-desk.index'))->assertOk();

        // Direct membership assignment is blocked.
        $newStaff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        try {
            app(BusinessMembershipService::class)->assign(
                $this->owner,
                $newStaff,
                $this->company,
                $branch->id,
                BusinessAccessService::EMPLOYEE_SELLER
            );
            $this->fail('Expected ValidationException when employee_seller_enabled is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        // Recruitment posting for employee_seller is blocked.
        try {
            app(RecruitmentService::class)->createPosting($this->owner, [
                'title' => 'Blocked Posting',
                'position_type' => BusinessAccessService::EMPLOYEE_SELLER,
                'branch_ids' => [$branch->id],
                'summary' => 'Blocked',
                'description' => 'Blocked description',
                'responsibilities' => 'Blocked',
                'requirements' => 'Blocked',
                'employment_type' => 'full_time',
                'status' => 'open',
            ]);
            $this->fail('Expected ValidationException for createPosting when employee_seller_enabled is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('position_type', $exception->errors());
        }

        // Offer issuance for pending employee_seller application is blocked.
        try {
            app(RecruitmentService::class)->issueOffer(
                $application,
                $this->owner,
                $branch->id,
                'Standard terms',
                '25000 BDT',
                now()->addDays(3)
            );
            $this->fail('Expected ValidationException for issueOffer when employee_seller_enabled is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('offer', $exception->errors());
        }

        $this->config->set('features.employee_seller_enabled', true, $this->company->id);

        app(BusinessMembershipService::class)->assign(
            $this->owner,
            $newStaff,
            $this->company,
            $branch->id,
            BusinessAccessService::EMPLOYEE_SELLER
        );

        $this->assertDatabaseHas('business_memberships', [
            'user_id' => $newStaff->id,
            'company_id' => $this->company->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);
    }

    public function test_offline_customer_creation_is_blocked_when_disabled_but_existing_customer_pos_checkout_works(): void
    {
        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'POS Branch',
            'code' => 'POS-01',
            'address' => '456 Bark Ave',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);

        $employee = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $employee->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $verifiedCustomer = User::factory()->create([
            'role' => 'customer',
            'email' => 'verified-pos@example.test',
            'email_verified_at' => now(),
        ]);

        $category = ProductCategory::create([
            'name' => 'POS Treats',
            'slug' => 'pos-treats',
            'is_active' => true,
        ]);
        $this->actingAs($this->owner);
        $product = Product::create([
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'product_category_id' => $category->id,
            'name' => 'Chew Bone',
            'slug' => 'chew-bone',
            'sku' => 'CHEW-001',
            'price_minor' => 1500,
            'currency' => 'USD',
            'stock_quantity' => 10,
            'is_active' => true,
            'is_published' => true,
        ]);

        $this->config->set('features.offline_customer_enabled', false, $this->company->id);

        $this->actingAs($employee)
            ->post(route('admin.sales-desk.cart.add', $product->id), ['quantity' => 1])
            ->assertRedirect();

        $this->actingAs($employee)
            ->get(route('admin.sales-desk.index'))
            ->assertOk()
            ->assertSee('Offline / walk-in customer creation is currently disabled by the Shop Owner.');

        // Walk-in creation without customer_id is blocked.
        $key1 = (string) session('employee_sales_desk.submission_key');
        $this->actingAs($employee)->post(route('admin.sales-desk.checkout'), [
            'submission_key' => $key1,
            'customer_name' => 'Walk-in Guest',
            'customer_email' => 'walkin-blocked@example.test',
            'customer_phone' => '01700000099',
            'confirmed' => '1',
        ])->assertSessionHasErrors('customer_name');

        $this->assertDatabaseMissing('users', ['email' => 'walkin-blocked@example.test']);
        $this->assertDatabaseCount('orders', 0);

        // Existing verified customer POS order still succeeds.
        $this->actingAs($employee)->post(route('admin.sales-desk.cart.add', $product->id), ['quantity' => 1])->assertRedirect();
        $key2 = (string) session('employee_sales_desk.submission_key');
        $this->actingAs($employee)->post(route('admin.sales-desk.checkout'), [
            'submission_key' => $key2,
            'customer_id' => $verifiedCustomer->id,
            'customer_phone' => '01700000098',
            'confirmed' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('orders', 1);

        // Enabling offline_customer_enabled allows walk-in creation.
        $this->config->set('features.offline_customer_enabled', true, $this->company->id);
        $this->actingAs($employee)->post(route('admin.sales-desk.cart.add', $product->id), ['quantity' => 1])->assertRedirect();
        $key3 = (string) session('employee_sales_desk.submission_key');
        $this->actingAs($employee)->post(route('admin.sales-desk.checkout'), [
            'submission_key' => $key3,
            'customer_name' => 'Walk-in Allowed',
            'customer_email' => 'walkin-allowed@example.test',
            'customer_phone' => '01700000097',
            'confirmed' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('orders', ['customer_email' => 'walkin-allowed@example.test']);
        $this->assertDatabaseCount('orders', 2);
    }

    public function test_multi_staff_flag_allows_single_staff_and_blocks_second_staff_until_enabled(): void
    {
        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Staff Branch',
            'code' => 'STF-01',
            'address' => '789 Paw Rd',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);

        $this->config->set('features.multi_staff_enabled', false, $this->company->id);

        $firstStaff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        app(BusinessMembershipService::class)->assign(
            $this->owner,
            $firstStaff,
            $this->company,
            $branch->id,
            BusinessAccessService::MANAGER
        );

        $secondStaff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        try {
            app(BusinessMembershipService::class)->assign(
                $this->owner,
                $secondStaff,
                $this->company,
                $branch->id,
                BusinessAccessService::EMPLOYEE_SELLER
            );
            $this->fail('Expected ValidationException when multi_staff_enabled is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user_id', $exception->errors());
        }

        try {
            app(InvitationService::class)->createInvitation([
                'email' => 'second-manager@example.test',
                'name' => 'Second Manager',
                'role' => BusinessAccessService::MANAGER,
                'branch_id' => $branch->id,
                'company_id' => $this->company->id,
            ], $this->owner);
            $this->fail('Expected ValidationException for invitation when multi_staff_enabled is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->config->set('features.multi_staff_enabled', true, $this->company->id);

        app(BusinessMembershipService::class)->assign(
            $this->owner,
            $secondStaff,
            $this->company,
            $branch->id,
            BusinessAccessService::EMPLOYEE_SELLER
        );

        $this->assertDatabaseHas('business_memberships', [
            'user_id' => $secondStaff->id,
            'company_id' => $this->company->id,
            'is_active' => true,
        ]);
    }

    public function test_multi_branch_flag_blocks_additional_branch_creation_until_enabled(): void
    {
        Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Main Branch',
            'code' => 'MAIN-01',
            'address' => '100 Main St',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);

        $this->config->set('features.multi_branch_enabled', false, $this->company->id);

        $this->actingAs($this->owner)->post(route('admin.settings.branches.store'), [
            'name' => 'Second Branch',
            'code' => 'SEC-02',
            'address' => '200 Second St',
            'city' => 'Dhaka',
        ])->assertSessionHasErrors('name');

        $this->actingAs($this->owner)->post(route('admin.business.branches.store'), [
            'company_id' => $this->company->id,
            'name' => 'Second Branch Alt',
            'code' => 'SEC-03',
            'address' => '300 Third St',
            'city' => 'Dhaka',
        ])->assertSessionHasErrors('name');

        $this->assertDatabaseMissing('branches', ['code' => 'SEC-02']);
        $this->assertDatabaseMissing('branches', ['code' => 'SEC-03']);

        $this->config->set('features.multi_branch_enabled', true, $this->company->id);

        $this->actingAs($this->owner)->post(route('admin.settings.branches.store'), [
            'name' => 'Second Branch',
            'code' => 'SEC-02',
            'address' => '200 Second St',
            'city' => 'Dhaka',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('branches', ['code' => 'SEC-02', 'company_id' => $this->company->id]);
    }

    public function test_feature_flags_are_independent_and_invalidate_cache_immediately(): void
    {
        $this->config->set('features.employee_seller_enabled', false, $this->company->id);

        $this->assertFalse((bool) $this->config->get('features.employee_seller_enabled', true, $this->company->id));
        $this->assertTrue((bool) $this->config->get('features.marketplace_seller_enabled', true, $this->company->id));
        $this->assertTrue((bool) $this->config->get('features.online_customer_enabled', true, $this->company->id));
        $this->assertTrue((bool) $this->config->get('features.offline_customer_enabled', true, $this->company->id));
        $this->assertFalse((bool) $this->config->get('features.multi_staff_enabled', false, $this->company->id));
        $this->assertFalse((bool) $this->config->get('features.multi_branch_enabled', false, $this->company->id));

        $this->config->set('features.employee_seller_enabled', true, $this->company->id);
        $this->assertTrue((bool) $this->config->get('features.employee_seller_enabled', true, $this->company->id));
    }
}
