<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Models\AdminAuditLog;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\SalesReportingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Batch22AuthorizationAuditTest extends TestCase
{
    use RefreshDatabase;

    private function resetCompanyFixture(string $name, string $slug, string $email): Company
    {
        AdminAuditLog::query()->withoutGlobalScopes()->delete();
        Order::query()->withoutGlobalScopes()->delete();
        Product::query()->withoutGlobalScopes()->delete();
        ProductCategory::query()->withoutGlobalScopes()->delete();
        BusinessMembership::query()->delete();
        Branch::query()->withoutGlobalScopes()->delete();
        CompanySetting::query()->delete();

        $company = Company::query()->withoutGlobalScopes()->first();
        if ($company instanceof Company) {
            $company->update([
                'name' => $name,
                'slug' => $slug,
                'contact_email' => $email,
                'is_active' => true,
            ]);

            return $company->fresh();
        }

        return Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'contact_email' => $email,
            'is_active' => true,
        ]);
    }

    public function test_branch_manager_isolation_across_two_branches_and_inactive_states(): void
    {
        $company = $this->resetCompanyFixture('Audit Pet Co', 'audit-pet-co', 'owner@auditpet.test');

        $branchA = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'North Branch',
            'code' => 'NORTH',
            'is_active' => true,
        ]);
        $branchB = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'South Branch',
            'code' => 'SOUTH',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['role' => 'admin', 'name' => 'Audit Owner']);
        BusinessMembership::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        $managerA = User::factory()->create(['role' => 'staff', 'name' => 'Manager Alpha']);
        $membershipA = BusinessMembership::query()->create([
            'user_id' => $managerA->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $staffA = User::factory()->create(['role' => 'staff', 'name' => 'Seller Alpha']);
        BusinessMembership::query()->create([
            'user_id' => $staffA->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $managerB = User::factory()->create(['role' => 'staff', 'name' => 'Manager Beta']);
        BusinessMembership::query()->create([
            'user_id' => $managerB->id,
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $staffB = User::factory()->create(['role' => 'staff', 'name' => 'Seller Beta']);
        BusinessMembership::query()->create([
            'user_id' => $staffB->id,
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $category = ProductCategory::query()->create([
            'company_id' => $company->id,
            'name' => 'Food',
            'slug' => 'food',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        $productA = Product::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'product_category_id' => $category->id,
            'name' => 'North Low Stock Kibble',
            'slug' => 'north-low-stock-kibble',
            'sku' => 'SKU-NORTH-1',
            'price_minor' => 2500,
            'stock_quantity' => 1,
            'low_stock_threshold' => 5,
            'is_published' => true,
        ]);
        $productB = Product::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'product_category_id' => $category->id,
            'name' => 'South Low Stock Kibble',
            'slug' => 'south-low-stock-kibble',
            'sku' => 'SKU-SOUTH-1',
            'price_minor' => 3000,
            'stock_quantity' => 1,
            'low_stock_threshold' => 5,
            'is_published' => true,
        ]);

        $orderAPending = Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'order_number' => 'PH-AUDIT-A-PEND',
            'customer_name' => 'Customer North 1',
            'customer_email' => 'cn1@audit.test',
            'shipping_address' => '1 North St',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 15000,
            'delivery_fee_minor' => 0,
            'total_minor' => 15000,
            'sales_channel' => SalesChannel::Online,
        ]);
        Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'order_number' => 'PH-AUDIT-A-PAID',
            'customer_name' => 'Customer North 2',
            'customer_email' => 'cn2@audit.test',
            'shipping_address' => '2 North St',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 25000,
            'delivery_fee_minor' => 0,
            'total_minor' => 25000,
            'sales_channel' => SalesChannel::Online,
        ]);
        $orderBPending = Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'order_number' => 'PH-AUDIT-B-PEND',
            'customer_name' => 'Customer South 1',
            'customer_email' => 'cs1@audit.test',
            'shipping_address' => '1 South St',
            'shipping_city' => 'Chattogram',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 45000,
            'delivery_fee_minor' => 0,
            'total_minor' => 45000,
            'sales_channel' => SalesChannel::Online,
        ]);
        Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'order_number' => 'PH-AUDIT-B-PAID',
            'customer_name' => 'Customer South 2',
            'customer_email' => 'cs2@audit.test',
            'shipping_address' => '2 South St',
            'shipping_city' => 'Chattogram',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 99000,
            'delivery_fee_minor' => 0,
            'total_minor' => 99000,
            'sales_channel' => SalesChannel::Online,
        ]);

        $logA = AdminAuditLog::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'user_id' => $managerA->id,
            'action' => 'branch_a.action',
            'description' => 'AUDIT-LOG-BRANCH-A',
        ]);
        $logB = AdminAuditLog::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'user_id' => $managerB->id,
            'action' => 'branch_b.action',
            'description' => 'AUDIT-LOG-BRANCH-B',
        ]);

        // Database-level scope checks while authenticated as Manager A
        $this->actingAs($managerA);

        $visibleLowStockIds = Product::lowStock()->pluck('id')->all();
        $this->assertSame([$productA->id], $visibleLowStockIds);
        $this->assertNotContains($productB->id, $visibleLowStockIds);

        $visibleAuditIds = AdminAuditLog::query()->pluck('id')->all();
        $this->assertSame([$logA->id], $visibleAuditIds);
        $this->assertNotContains($logB->id, $visibleAuditIds);

        $visibleOrderIds = Order::query()->pluck('id')->all();
        $this->assertContains($orderAPending->id, $visibleOrderIds);
        $this->assertNotContains($orderBPending->id, $visibleOrderIds);

        $reports = app(SalesReportingService::class);
        $branchSummary = $reports->summary($reports->branchOrders($membershipA));
        $this->assertSame(2, $branchSummary['order_count']);
        $this->assertSame(40000, $branchSummary['order_value_minor']);

        // Dashboard view assertions (A.1 - A.5)
        $response = $this->get(route('admin.dashboard'));
        $response->assertOk();
        $response->assertViewIs('admin.dashboards.branch-manager');
        $response->assertViewHas('lowStockCount', 1);
        $response->assertViewHas('pendingOrdersCount', 1);
        $response->assertViewHas('summary', fn (array $summary): bool => $summary['order_value_minor'] === 40000 && $summary['order_count'] === 2);
        $response->assertSee('Seller Alpha');
        $response->assertDontSee('Seller Beta');
        $response->assertDontSee('Manager Beta');
        $response->assertSee('PH-AUDIT-A-PEND');
        $response->assertDontSee('PH-AUDIT-B-PEND');
        $response->assertSee('AUDIT-LOG-BRANCH-A');
        $response->assertDontSee('AUDIT-LOG-BRANCH-B');

        // A.6: Direct URL access to Branch B order vs Branch A order (HasBusinessScope hides Branch B order -> 404)
        $this->get(route('admin.orders.show', $orderAPending))->assertOk();
        $this->get(route('admin.orders.show', $orderBPending))->assertNotFound();

        // A.7: Inactive membership fails closed
        $membershipA->update(['is_active' => false]);
        $this->get(route('admin.dashboard'))->assertForbidden();

        // A.7: Inactive branch fails closed even when membership is active
        $membershipA->update(['is_active' => true]);
        $branchA->update(['is_active' => false]);
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_employee_seller_isolation_and_inactive_membership_fail_closed(): void
    {
        $company = $this->resetCompanyFixture('Seller Audit Co', 'seller-audit-co', 'owner@selleraudit.test');
        $branchA = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Main Desk Branch',
            'code' => 'MAIN',
            'is_active' => true,
        ]);
        $branchB = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Remote Desk Branch',
            'code' => 'REMOTE',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['role' => 'admin']);
        BusinessMembership::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        $employeeA1 = User::factory()->create(['role' => 'staff', 'name' => 'Employee A1']);
        $membershipA1 = BusinessMembership::query()->create([
            'user_id' => $employeeA1->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $employeeA2 = User::factory()->create(['role' => 'staff', 'name' => 'Employee A2']);
        BusinessMembership::query()->create([
            'user_id' => $employeeA2->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $employeeB1 = User::factory()->create(['role' => 'staff', 'name' => 'Employee B1']);
        BusinessMembership::query()->create([
            'user_id' => $employeeB1->id,
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $staffWithoutMembership = User::factory()->create(['role' => 'staff', 'name' => 'Unassigned Staff']);

        // Create POS orders as each respective employee so Order::booted() attributes employee_seller_id accurately
        $this->actingAs($employeeA1);
        Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'order_number' => 'PH-POS-A1',
            'customer_name' => 'Walk-in A1',
            'customer_email' => 'walkina1@audit.test',
            'shipping_address' => 'Desk',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 12000,
            'delivery_fee_minor' => 0,
            'total_minor' => 12000,
            'sales_channel' => SalesChannel::PointOfSale,
        ]);

        $this->actingAs($employeeA2);
        Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'order_number' => 'PH-POS-A2',
            'customer_name' => 'Walk-in A2',
            'customer_email' => 'walkina2@audit.test',
            'shipping_address' => 'Desk',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 34000,
            'delivery_fee_minor' => 0,
            'total_minor' => 34000,
            'sales_channel' => SalesChannel::PointOfSale,
        ]);

        $this->actingAs($employeeB1);
        Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'order_number' => 'PH-POS-B1',
            'customer_name' => 'Walk-in B1',
            'customer_email' => 'walkinb1@audit.test',
            'shipping_address' => 'Desk',
            'shipping_city' => 'Chattogram',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 56000,
            'delivery_fee_minor' => 0,
            'total_minor' => 56000,
            'sales_channel' => SalesChannel::PointOfSale,
        ]);

        // B.1, B.2, B.3, B.5: Employee A1 sees only own POS sales & assigned branch, never peer/branch/owner data
        $this->actingAs($employeeA1);
        $response = $this->get(route('admin.dashboard'));
        $response->assertOk();
        $response->assertViewIs('admin.dashboards.employee-seller');
        $response->assertViewHas('branch', fn (Branch $branch): bool => $branch->id === $branchA->id);
        $response->assertViewHas('summary', fn (array $summary): bool => $summary['order_count'] === 1 && $summary['order_value_minor'] === 12000);
        $response->assertViewMissing('assignedStaff');
        $response->assertViewMissing('lowStockCount');
        $response->assertViewMissing('recentAuditLogs');
        $response->assertViewMissing('wizardState');
        $response->assertSee('PH-POS-A1');
        $response->assertSee('Main Desk Branch');
        $response->assertDontSee('PH-POS-A2');
        $response->assertDontSee('PH-POS-B1');
        $response->assertDontSee('Remote Desk Branch');

        $this->get(route('admin.orders.index'))->assertForbidden();
        $this->get(route('admin.sales-reports.business'))->assertForbidden();
        $this->get(route('admin.setup-wizard.index'))->assertForbidden();

        // B.4: Inactive seller membership fails closed
        $membershipA1->update(['is_active' => false]);
        $this->get(route('admin.dashboard'))->assertForbidden();

        // B.4: Staff user without active membership fails closed
        $this->actingAs($staffWithoutMembership);
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.sales-desk.index'))->assertForbidden();
    }

    public function test_setup_wizard_authorization_company_scoping_and_non_duplication(): void
    {
        $company = $this->resetCompanyFixture('Wizard Audit Co', 'wizard-audit-co', 'owner@wizard.test');
        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Wizard Branch',
            'code' => 'WIZ-1',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['role' => 'admin']);
        BusinessMembership::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        $secondaryAdmin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'staff']);
        BusinessMembership::query()->create([
            'user_id' => $manager->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);
        $employee = User::factory()->create(['role' => 'staff']);
        BusinessMembership::query()->create([
            'user_id' => $employee->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);
        $marketplaceSeller = User::factory()->create(['role' => 'seller']);
        $customer = User::factory()->create(['role' => 'customer']);

        // C.2 & C.3: Secondary Platform Admin, Manager, Employee, Marketplace Seller, and Customer are denied
        foreach ([$secondaryAdmin, $manager, $employee, $marketplaceSeller, $customer] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser);
            $this->get(route('admin.setup-wizard.index'))->assertForbidden();
            $this->post(route('admin.setup-wizard.dismiss'))->assertForbidden();
            $this->post(route('admin.setup-wizard.resume'))->assertForbidden();
        }

        // C.1, C.4, C.5, C.6, C.7: Active Owner accesses, dismisses, reloads, resumes without duplicating records
        $this->actingAs($owner);
        $this->get(route('admin.setup-wizard.index'))
            ->assertOk()
            ->assertViewHas('wizardState', fn (array $state): bool => $state['required_completed'] === 2
                && $state['is_dismissed'] === false);

        $this->post(route('admin.setup-wizard.dismiss'))->assertRedirect();

        // C.4: Company-scoped setting persisted in company_settings
        $setting = CompanySetting::query()
            ->where('company_id', $company->id)
            ->where('key', 'setup.wizard_dismissed')
            ->first();
        $this->assertNotNull($setting);
        $this->assertSame('true', (string) $setting->value);

        // C.5 & C.6: Dismissal does not mark incomplete steps complete after reload
        $this->get(route('admin.setup-wizard.index'))
            ->assertOk()
            ->assertViewHas('wizardState', function (array $state): bool {
                $steps = collect($state['steps'])->keyBy('key');

                return $state['is_dismissed'] === true
                    && $state['required_completed'] === 2
                    && $steps->get('shop_configuration')['completed'] === false
                    && $steps->get('first_product')['completed'] === false;
            });

        $this->post(route('admin.setup-wizard.resume'))->assertRedirect(route('admin.setup-wizard.index'));
        $this->get(route('admin.dashboard'))->assertOk();

        // C.7: Existing records never duplicated
        $this->assertSame(1, Company::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, Branch::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, Product::query()->withoutGlobalScopes()->count());
    }
}
