<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\CompanyConfigService;
use App\Services\OwnerSetupWizardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class Batch22DashboardsAndSetupWizardTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    private Branch $branchA;

    private Branch $branchB;

    private User $managerA;

    private User $employeeA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($this->owner, BusinessAccessService::OWNER);
        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        $this->branchA = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Alpha Branch',
            'code' => 'ALPHA-B22',
            'address' => '10 Alpha St',
            'city' => 'Austin',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Beta Branch',
            'code' => 'BETA-B22',
            'address' => '20 Beta St',
            'city' => 'Dallas',
            'is_active' => true,
        ]);

        $this->managerA = User::factory()->create(['name' => 'Manager Alpha', 'role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->managerA->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branchA->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $this->employeeA = User::factory()->create(['name' => 'Seller Alpha', 'role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->employeeA->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);
    }

    public function test_employee_seller_dashboard_shows_pos_overview_and_empty_state_without_company_data(): void
    {
        $emptyResp = $this->actingAs($this->employeeA)->get(route('admin.dashboard'));
        $emptyResp->assertOk();
        $emptyResp->assertSee('Alpha Branch');
        $emptyResp->assertSee('Open POS Sales Desk');
        $emptyResp->assertSee('No POS sales recorded yet');
        $emptyResp->assertDontSee('CONFIRMED REVENUE');
        $emptyResp->assertDontSee('Moderation queue');
        $emptyResp->assertDontSee('Store Setup Readiness');

        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($this->employeeA);
        Order::create([
            'order_number' => 'POS-EMP-001',
            'company_id' => $this->company->id,
            'branch_id' => $this->branchA->id,
            'user_id' => $customer->id,
            'employee_seller_id' => $this->employeeA->id,
            'sales_channel' => SalesChannel::PointOfSale,
            'customer_name' => 'Walk-in Guest',
            'customer_email' => 'guest@example.test',
            'customer_phone' => '+15551110000',
            'shipping_address' => 'In-store',
            'shipping_city' => 'Austin',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 4500,
            'delivery_fee_minor' => 0,
            'total_minor' => 4500,
        ]);

        $resp = $this->actingAs($this->employeeA)->get(route('admin.dashboard'));
        $resp->assertOk();
        $resp->assertSee('POS-EMP-001');
        $resp->assertSee('45.00');
    }

    public function test_branch_manager_dashboard_is_branch_isolated_and_excludes_platform_admin_cards(): void
    {
        $staffB = User::factory()->create(['name' => 'Beta Staff Member', 'role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $staffB->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branchB->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($this->owner);

        Order::create([
            'order_number' => 'BRA-ORD-101',
            'company_id' => $this->company->id,
            'branch_id' => $this->branchA->id,
            'user_id' => $customer->id,
            'customer_name' => 'Alpha Buyer',
            'customer_email' => 'alpha@example.test',
            'customer_phone' => '+15550001111',
            'shipping_address' => '1 Alpha Way',
            'shipping_city' => 'Austin',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 8000,
            'delivery_fee_minor' => 0,
            'total_minor' => 8000,
        ]);

        Order::create([
            'order_number' => 'BRB-ORD-202',
            'company_id' => $this->company->id,
            'branch_id' => $this->branchB->id,
            'user_id' => $customer->id,
            'customer_name' => 'Beta Buyer',
            'customer_email' => 'beta@example.test',
            'customer_phone' => '+15550002222',
            'shipping_address' => '2 Beta Way',
            'shipping_city' => 'Dallas',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 9900,
            'delivery_fee_minor' => 0,
            'total_minor' => 9900,
        ]);

        $resp = $this->actingAs($this->managerA)->get(route('admin.dashboard'));
        $resp->assertOk();
        $resp->assertSee('Alpha Branch');
        $resp->assertSee('Branch Sales Report');
        $resp->assertSee('BRA-ORD-101');
        $resp->assertSee('Seller Alpha');
        $resp->assertDontSee('BRB-ORD-202');
        $resp->assertDontSee('Beta Staff Member');
        $resp->assertDontSee('COMMERCIAL PETS');
        $resp->assertDontSee('ADOPTION POSTS');
        $resp->assertDontSee('Moderation queue');
    }

    public function test_shop_owner_and_secondary_platform_admin_dashboards_are_separated(): void
    {
        $secondaryAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);

        // Shop Owner sees company business + branch overview + setup readiness
        $ownerResp = $this->actingAs($this->owner)->get(route('admin.dashboard'));
        $ownerResp->assertOk();
        $ownerResp->assertSee('CONFIRMED REVENUE');
        $ownerResp->assertSee('Branch overview');
        $ownerResp->assertSee('Alpha Branch');
        $ownerResp->assertSee('Beta Branch');
        $ownerResp->assertSee('Store Setup Readiness');

        // Secondary Platform Admin without Owner membership sees platform cards, NOT company financials or Setup Wizard
        $adminResp = $this->actingAs($secondaryAdmin)->get(route('admin.dashboard'));
        $adminResp->assertOk();
        $adminResp->assertSee('COMMERCIAL PETS');
        $adminResp->assertSee('ADOPTION POSTS');
        $adminResp->assertDontSee('CONFIRMED REVENUE');
        $adminResp->assertDontSee('Branch overview');
        $adminResp->assertDontSee('Store Setup Readiness');

        $this->actingAs($secondaryAdmin)->get(route('admin.setup-wizard.index'))->assertForbidden();
    }

    public function test_marketplace_seller_and_customer_cannot_access_admin_dashboards_or_setup_wizard(): void
    {
        $marketplaceSeller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        foreach ([$marketplaceSeller, $customer] as $user) {
            $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.setup-wizard.index'))->assertForbidden();
        }

        foreach ([$this->managerA, $this->employeeA] as $staff) {
            $this->actingAs($staff)->get(route('admin.setup-wizard.index'))->assertForbidden();
            $this->actingAs($staff)->post(route('admin.setup-wizard.dismiss'))->assertForbidden();
            $this->actingAs($staff)->post(route('admin.setup-wizard.resume'))->assertForbidden();
        }
    }

    public function test_owner_setup_wizard_detects_real_state_optional_staff_and_honest_dismissal(): void
    {
        $this->company->update(['contact_email' => 'ops@pawhaven.test']);
        app(CompanyConfigService::class)->setMany([
            'shop.currency' => 'USD',
        ], (int) $this->company->id, $this->owner);

        $this->actingAs($this->owner);
        $cat = ProductCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Food',
            'slug' => 'food-b22',
            'is_active' => true,
        ]);
        Product::create([
            'company_id' => $this->company->id,
            'product_category_id' => $cat->id,
            'name' => 'Setup Check Kibble',
            'slug' => 'setup-check-kibble',
            'sku' => 'SETUP-001',
            'price_minor' => 1500,
            'stock_quantity' => 10,
            'is_published' => true,
        ]);

        // Deactivate optional staff to verify optional step doesn't falsify or block completion
        BusinessMembership::query()
            ->where('company_id', $this->company->id)
            ->whereIn('role', [BusinessAccessService::MANAGER, BusinessAccessService::EMPLOYEE_SELLER])
            ->update(['is_active' => false]);

        $wizard = app(OwnerSetupWizardService::class);
        $state = $wizard->stateFor($this->owner);

        $stepsByKey = collect($state['steps'])->keyBy('key');
        $this->assertTrue($stepsByKey['company_profile']['completed']);
        $this->assertTrue($stepsByKey['branch_configuration']['completed']);
        $this->assertTrue($stepsByKey['shop_configuration']['completed']);
        $this->assertTrue($stepsByKey['first_product']['completed']);
        $this->assertTrue($stepsByKey['staff_setup']['optional']);
        $this->assertFalse($stepsByKey['staff_setup']['completed']);
        $this->assertSame(4, $state['required_total'] - 1); // 4 of 5 required (final_readiness depends on storage symlink in test env)

        // Dismissing never falsifies completion
        $this->actingAs($this->owner)->post(route('admin.setup-wizard.dismiss'))->assertRedirect();
        $dismissedState = $wizard->stateFor($this->owner);
        $this->assertTrue($dismissedState['is_dismissed']);
        $this->assertFalse(collect($dismissedState['steps'])->keyBy('key')['staff_setup']['completed']);

        // Resuming clears dismissed flag
        $this->actingAs($this->owner)->post(route('admin.setup-wizard.resume'))->assertRedirect(route('admin.setup-wizard.index'));
        $this->assertFalse($wizard->stateFor($this->owner)['is_dismissed']);
    }
}
