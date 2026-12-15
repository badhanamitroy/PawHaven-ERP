<?php

namespace Tests\Feature\Admin;

use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\BusinessAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class Batch21NavigationAndLayoutTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $employeeSeller;

    private Company $company;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($this->owner, BusinessAccessService::OWNER);
        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        $this->branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Batch 2.1 Branch',
            'code' => 'B21-MAIN',
            'address' => '100 Main St',
            'city' => 'Austin',
            'is_active' => true,
        ]);

        $this->manager = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->manager->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $this->employeeSeller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->employeeSeller->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);
    }

    public function test_navigation_visibility_and_route_protection_across_roles(): void
    {
        // Shop Owner sees admin-only & owner links
        $ownerDash = $this->actingAs($this->owner)->get(route('admin.dashboard'));
        $ownerDash->assertOk();
        $ownerDash->assertSee('Breed Profiles');
        $ownerDash->assertSee('Adoption &amp; Community Hub', false);
        $ownerDash->assertSee('Moderation Queue');
        $ownerDash->assertSee('Business Sales');
        $ownerDash->assertSee('Feature Flags');

        // Branch Manager sees branch ops, NOT admin-only links
        $managerDash = $this->actingAs($this->manager)->get(route('admin.dashboard'));
        $managerDash->assertOk();
        $managerDash->assertSee('Branch Sales');
        $managerDash->assertSee('Customer Orders');
        $managerDash->assertSee('Order Fulfilment');
        $managerDash->assertSee('Customer Directory');
        $managerDash->assertSee('Products Catalog');
        $managerDash->assertDontSee('Breed Profiles');
        $managerDash->assertDontSee('Adoption &amp; Community Hub', false);
        $managerDash->assertDontSee('Moderation Queue');
        $managerDash->assertDontSee('Feature Flags');
        $managerDash->assertDontSee('Business Sales');

        // Employee Seller sees POS, My Sales & read-only Product Catalog, NOT manager/admin links
        $sellerDash = $this->actingAs($this->employeeSeller)->get(route('admin.dashboard'));
        $sellerDash->assertOk();
        $sellerDash->assertSee('Employee Sales Desk');
        $sellerDash->assertSee('My Sales');
        $sellerDash->assertSee('Products Catalog');
        $sellerDash->assertDontSee('Breed Profiles');
        $sellerDash->assertDontSee('Adoption &amp; Community Hub', false);
        $sellerDash->assertDontSee('Customer Orders');
        $sellerDash->assertDontSee('Moderation Queue');
        $sellerDash->assertDontSee('Careers &amp; access', false);

        // Unauthorized destinations remain protected (403)
        foreach ([$this->manager, $this->employeeSeller] as $staffUser) {
            $this->actingAs($staffUser)->get(route('admin.breeds.index'))->assertForbidden();
            $this->actingAs($staffUser)->get(route('admin.community.index'))->assertForbidden();
            $this->actingAs($staffUser)->get(route('admin.marketplace.moderation.index'))->assertForbidden();
            $this->actingAs($staffUser)->get(route('admin.system.index'))->assertForbidden();
        }
    }

    public function test_admin_subpages_render_single_h1_without_duplicate_layout_header(): void
    {
        $ownerPages = [
            route('admin.orders.index'),
            route('admin.products.index'),
            route('admin.inventory.index'),
            route('admin.fulfilment.index'),
            route('admin.pricing.index'),
        ];

        foreach ($ownerPages as $url) {
            $response = $this->actingAs($this->owner)->get($url);
            $response->assertOk();
            $this->assertSame(1, substr_count($response->getContent(), '<h1'), "Expected exactly 1 <h1> on {$url}");
        }

        $salesDesk = $this->actingAs($this->employeeSeller)->get(route('admin.sales-desk.index'));
        $salesDesk->assertOk();
        $this->assertSame(1, substr_count($salesDesk->getContent(), '<h1'));

        $branchSales = $this->actingAs($this->manager)->get(route('admin.sales-reports.branch'));
        $branchSales->assertOk();
        $this->assertSame(1, substr_count($branchSales->getContent(), '<h1'));
    }

    public function test_accessibility_attributes_on_moderation_select_and_orders_search(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $category = PetCategory::create(['name' => 'Dogs', 'slug' => 'dogs']);
        $listing = PetListing::create([
            'seller_id' => $seller->id,
            'pet_category_id' => $category->id,
            'title' => 'Accessibility Test Pup',
            'description' => 'Healthy pup for accessibility check.',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 15000,
            'location' => 'Austin, TX',
            'status' => PetListingStatus::PendingReview,
        ]);

        $modResponse = $this->actingAs($this->owner)->get(route('admin.marketplace.moderation.index'));
        $modResponse->assertOk();
        $modResponse->assertSee('id="reason-preset-'.$listing->id.'"', false);
        $modResponse->assertSee('name="reason_preset"', false);
        $modResponse->assertSee('aria-label="Standard rejection reason for Accessibility Test Pup"', false);

        $ordersResponse = $this->actingAs($this->owner)->get(route('admin.orders.index'));
        $ordersResponse->assertOk();
        $ordersResponse->assertSee('for="orders-search"', false);
        $ordersResponse->assertSee('id="orders-search"', false);
        $ordersResponse->assertSee('aria-label="Search orders by number, customer name, or email"', false);
    }
}
