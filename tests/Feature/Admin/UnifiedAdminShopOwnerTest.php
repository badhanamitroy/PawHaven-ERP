<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AdminAuditLog;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\BusinessMembershipService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class UnifiedAdminShopOwnerTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
    }

    public function test_primary_admin_with_active_owner_membership_unifies_platform_and_company_owner_privileges_without_pos_access(): void
    {
        Mail::fake();

        $branch = $this->createBranch('UNIFIED-01', 'Unified Main Branch');
        $ownerAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($ownerAdmin);

        $access = app(BusinessAccessService::class);
        $this->assertTrue($access->isShopOwner($ownerAdmin));
        $this->assertTrue($access->hasBusinessAccess($ownerAdmin));
        $this->assertTrue($access->canManageCompany($ownerAdmin, $this->company->id));
        $this->assertTrue($access->canManageEmployees($ownerAdmin, $this->company->id));

        // Both Platform Admin governance and Shop Owner operational routes succeed.
        $this->actingAs($ownerAdmin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Products Catalog')
            ->assertSee('Pricing & Promotions')
            ->assertSee('Feature Flags');
        $this->actingAs($ownerAdmin)->get(route('admin.brand.index'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.settings.features'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.products.index'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.pricing.index'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.categories.index'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.business.index'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.careers.approvals.index'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.sales-reports.business'))->assertOk();
        $this->actingAs($ownerAdmin)->get(route('admin.settings.shop'))->assertOk();

        // Can create products/categories and invite both Marketplace Sellers and Branch Managers.
        $this->actingAs($ownerAdmin)->post(route('admin.invitations.store'), [
            'role' => 'seller',
            'email' => 'unified-seller@example.test',
            'name' => 'Unified Seller',
        ])->assertRedirect(route('admin.invitations.index'));

        $this->actingAs($ownerAdmin)->post(route('admin.invitations.store'), [
            'role' => 'manager',
            'email' => 'unified-manager@example.test',
            'name' => 'Unified Manager',
            'branch_id' => $branch->id,
        ])->assertRedirect(route('admin.invitations.index'));

        $this->actingAs($ownerAdmin)->get(route('admin.invitations.index'))
            ->assertOk()
            ->assertSee('unified-seller@example.test')
            ->assertSee('unified-manager@example.test');

        // Audit trail shows both platform logs and company logs for Admin + Owner.
        AdminAuditLog::query()->withoutGlobalScope('business_access')->create([
            'user_id' => $ownerAdmin->id,
            'company_id' => null,
            'branch_id' => null,
            'action' => 'platform.check',
            'description' => 'Platform log visible to owner admin',
        ]);
        AdminAuditLog::query()->withoutGlobalScope('business_access')->create([
            'user_id' => $ownerAdmin->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'action' => 'company.check',
            'description' => 'Company log visible to owner admin',
        ]);

        $this->actingAs($ownerAdmin)->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Platform log visible to owner admin')
            ->assertSee('Company log visible to owner admin');

        // Primary Admin + Owner NEVER accesses Employee Seller POS Sales Desk or My Sales.
        $this->actingAs($ownerAdmin)->get(route('admin.sales-desk.index'))->assertForbidden();
        $this->actingAs($ownerAdmin)->get(route('admin.sales-reports.my'))->assertForbidden();
    }

    public function test_admin_without_active_owner_membership_fails_closed_for_business_operations(): void
    {
        $ownerAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($ownerAdmin);

        $secondaryAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $branch = $this->createBranch('SEC-01', 'Secondary Check Branch');

        AdminAuditLog::query()->withoutGlobalScope('business_access')->create([
            'user_id' => $ownerAdmin->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'action' => 'company.secret',
            'description' => 'Company operational audit hidden from secondary admin',
        ]);

        $access = app(BusinessAccessService::class);
        $this->assertFalse($access->isShopOwner($secondaryAdmin));
        $this->assertFalse($access->hasBusinessAccess($secondaryAdmin));
        $this->assertFalse($access->canManageCompany($secondaryAdmin, $this->company->id));
        $this->assertFalse($access->canManageEmployees($secondaryAdmin, $this->company->id));

        // Platform governance remains accessible.
        $this->actingAs($secondaryAdmin)->get(route('admin.brand.index'))->assertOk();
        $this->actingAs($secondaryAdmin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($secondaryAdmin)->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertDontSee('Company operational audit hidden from secondary admin');

        // Shop Owner routes and business operations must fail closed.
        $this->actingAs($secondaryAdmin)->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.pricing.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.orders.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.customers.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.business.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.careers.approvals.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.sales-desk.index'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->get(route('admin.settings.shop'))->assertForbidden();
        $this->actingAs($secondaryAdmin)->post(route('admin.invitations.store'), [
            'role' => 'manager',
            'email' => 'blocked-mgr@example.test',
            'branch_id' => $branch->id,
        ])->assertForbidden();
    }

    public function test_non_admins_cannot_hold_owner_and_admins_cannot_hold_branch_memberships(): void
    {
        $branch = $this->createBranch('INV-01', 'Invariant Branch');
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $seller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);

        foreach ([$staff, $seller, $customer] as $nonAdmin) {
            try {
                BusinessMembership::create([
                    'user_id' => $nonAdmin->id,
                    'company_id' => $this->company->id,
                    'branch_id' => null,
                    'role' => 'owner',
                    'is_active' => true,
                ]);
                $this->fail('Non-admin account must not hold an active owner membership.');
            } catch (ValidationException) {
                $this->assertDatabaseMissing('business_memberships', [
                    'user_id' => $nonAdmin->id,
                    'role' => 'owner',
                ]);
            }
        }

        foreach (['manager', 'seller'] as $branchRole) {
            try {
                BusinessMembership::create([
                    'user_id' => $admin->id,
                    'company_id' => $this->company->id,
                    'branch_id' => $branch->id,
                    'role' => $branchRole,
                    'is_active' => true,
                ]);
                $this->fail('Admin account must not hold a manager or employee seller membership.');
            } catch (ValidationException) {
                $this->assertDatabaseMissing('business_memberships', [
                    'user_id' => $admin->id,
                    'role' => $branchRole,
                ]);
            }
        }

        // Even legacy/corrupted staff+owner rows injected via raw SQL fail closed at authorization time.
        DB::table('business_memberships')->insert([
            'user_id' => $staff->id,
            'company_id' => $this->company->id,
            'branch_id' => null,
            'role' => 'owner',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $access = app(BusinessAccessService::class);
        $this->assertFalse($access->hasBusinessAccess($staff));
        $this->assertCount(0, $access->activeMemberships($staff));
        $this->actingAs($staff)->get(route('admin.products.index'))->assertForbidden();
    }

    public function test_primary_owner_cannot_be_removed_or_demoted_without_transfer(): void
    {
        $ownerAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($ownerAdmin);
        $secondaryAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $membership = BusinessMembership::query()->where('user_id', $ownerAdmin->id)->sole();

        // Owner membership cannot be deactivated directly.
        try {
            app(BusinessMembershipService::class)->deactivate($ownerAdmin, $membership);
            $this->fail('Owner membership must not be deactivated without transfer.');
        } catch (AuthorizationException) {
            $this->assertTrue($membership->fresh()->is_active);
        }

        // Secondary admin cannot demote Primary Admin + Owner away from admin role.
        $this->actingAs($secondaryAdmin)
            ->patch(route('admin.users.update-role', $ownerAdmin), ['role' => 'customer'])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error');
        $this->assertSame('admin', $ownerAdmin->fresh()->role);

        // Model-level save also rejects demotion while holding active owner membership.
        try {
            $ownerAdmin->role = 'customer';
            $ownerAdmin->save();
            $this->fail('Model save must prevent demoting an active Shop Owner.');
        } catch (ValidationException) {
            $this->assertSame('admin', $ownerAdmin->fresh()->role);
        }
    }

    public function test_branch_manager_employee_seller_and_marketplace_seller_remain_strictly_separated(): void
    {
        $branchA = $this->createBranch('ROLE-A', 'Role Branch A');
        $branchB = $this->createBranch('ROLE-B', 'Role Branch B');

        $ownerAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($ownerAdmin);

        $manager = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $employeeSeller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $marketplaceSeller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);

        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $this->company->id,
            'branch_id' => $branchA->id,
            'role' => 'manager',
            'is_active' => true,
        ]);
        BusinessMembership::create([
            'user_id' => $employeeSeller->id,
            'company_id' => $this->company->id,
            'branch_id' => $branchA->id,
            'role' => 'seller',
            'is_active' => true,
        ]);

        $this->actingAs($ownerAdmin);
        $category = ProductCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Separation Cat',
            'slug' => 'separation-cat',
            'is_active' => true,
        ]);
        $productA = Product::create([
            'company_id' => $this->company->id,
            'branch_id' => $branchA->id,
            'product_category_id' => $category->id,
            'name' => 'Branch A Item',
            'slug' => 'branch-a-item',
            'sku' => 'BRANCH-A-01',
            'price_minor' => 1500,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $productB = Product::create([
            'company_id' => $this->company->id,
            'branch_id' => $branchB->id,
            'product_category_id' => $category->id,
            'name' => 'Branch B Item',
            'slug' => 'branch-b-item',
            'sku' => 'BRANCH-B-01',
            'price_minor' => 1500,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        Order::create([
            'company_id' => $this->company->id,
            'branch_id' => $branchA->id,
            'order_number' => 'SEP-ORDER-A',
            'customer_name' => 'Branch A Customer',
            'customer_email' => 'brancha@example.test',
            'shipping_address' => '1 Main St',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 1500,
            'total_minor' => 1500,
        ]);

        // Branch Manager: branch A ops allowed, branch B / owner governance / platform / POS denied.
        $this->actingAs($manager)->get(route('admin.inventory.index'))->assertOk()
            ->assertSee($productA->name)
            ->assertDontSee($productB->name);
        $this->actingAs($manager)->get(route('admin.sales-reports.branch'))->assertOk();
        $this->actingAs($manager)->get(route('admin.pricing.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.sales-desk.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.brand.index'))->assertForbidden();

        // Employee Seller: POS and own sales allowed, manager/owner/platform denied.
        $this->actingAs($employeeSeller)->get(route('admin.sales-desk.index'))->assertOk();
        $this->actingAs($employeeSeller)->get(route('admin.sales-reports.my'))->assertOk();
        $this->actingAs($employeeSeller)->get(route('admin.sales-reports.branch'))->assertForbidden();
        $this->actingAs($employeeSeller)->get(route('admin.orders.index'))->assertForbidden();
        $this->actingAs($employeeSeller)->get(route('admin.brand.index'))->assertForbidden();

        // Marketplace Seller: seller portal allowed, all admin routes denied.
        $this->actingAs($marketplaceSeller)->get(route('seller.dashboard'))->assertOk();
        $this->actingAs($marketplaceSeller)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($marketplaceSeller)->get(route('admin.sales-desk.index'))->assertForbidden();
        $this->actingAs($marketplaceSeller)->get(route('admin.products.index'))->assertForbidden();
    }

    private function createBranch(string $code, string $name): Branch
    {
        return Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => $name,
            'code' => $code,
            'address' => '1 Example Road',
            'city' => 'Example City',
            'is_active' => true,
        ]);
    }
}
