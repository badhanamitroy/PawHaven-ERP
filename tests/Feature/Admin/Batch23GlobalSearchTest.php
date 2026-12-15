<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Enums\SalesChannel;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\Order;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\AdminGlobalSearchService;
use App\Services\BusinessAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Batch23GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private function resetCompanyFixture(): Company
    {
        PetListing::query()->delete();
        PetCategory::query()->delete();
        Order::query()->withoutGlobalScopes()->delete();
        Product::query()->withoutGlobalScopes()->delete();
        ProductCategory::query()->withoutGlobalScopes()->delete();
        BusinessMembership::query()->delete();
        Branch::query()->withoutGlobalScopes()->delete();

        $company = Company::query()->withoutGlobalScopes()->first();
        if ($company instanceof Company) {
            $company->update([
                'name' => 'Global Search Pet Co',
                'slug' => 'global-search-pet-co',
                'contact_email' => 'owner@globalsearch.test',
                'is_active' => true,
            ]);

            return $company->fresh();
        }

        return Company::query()->create([
            'name' => 'Global Search Pet Co',
            'slug' => 'global-search-pet-co',
            'contact_email' => 'owner@globalsearch.test',
            'is_active' => true,
        ]);
    }

    public function test_role_scoped_global_search_across_all_categories_and_direct_url_access(): void
    {
        $company = $this->resetCompanyFixture();
        $branchA = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Search North',
            'code' => 'SRCH-A',
            'is_active' => true,
        ]);
        $branchB = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Search South',
            'code' => 'SRCH-B',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['role' => 'admin', 'name' => 'Search Owner']);
        BusinessMembership::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        $secondaryAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Secondary Platform Admin']);

        $managerA = User::factory()->create(['role' => 'staff', 'name' => 'Search Manager A']);
        $managerMembershipA = BusinessMembership::query()->create([
            'user_id' => $managerA->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $employeeA1 = User::factory()->create(['role' => 'staff', 'name' => 'Search Seller A1']);
        $employeeMembershipA1 = BusinessMembership::query()->create([
            'user_id' => $employeeA1->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $employeeA2 = User::factory()->create(['role' => 'staff', 'name' => 'Search Seller A2']);
        BusinessMembership::query()->create([
            'user_id' => $employeeA2->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $customerA = User::factory()->create([
            'role' => 'customer',
            'name' => 'Aurora North',
            'email' => 'secret-aurora@example.test',
            'phone' => '01711000111',
        ]);
        $customerB = User::factory()->create([
            'role' => 'customer',
            'name' => 'Aurora South',
            'email' => 'secret-aurorab@example.test',
            'phone' => '01722000222',
        ]);

        $activeSeller = User::factory()->create([
            'role' => 'seller',
            'name' => 'Aurora Breeder',
            'email' => 'seller-private@example.test',
            'city' => 'Dhaka',
        ]);
        $suspendedSeller = User::factory()->create([
            'role' => 'seller',
            'name' => 'Aurora Suspended Seller',
            'email' => 'suspended-private@example.test',
            'city' => 'Sylhet',
            'suspended_at' => now(),
        ]);

        $this->actingAs($owner);

        $category = ProductCategory::query()->create([
            'company_id' => $company->id,
            'name' => 'Aurora Nutrition',
            'slug' => 'aurora-nutrition',
            'is_active' => true,
        ]);

        $productA = Product::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'product_category_id' => $category->id,
            'name' => 'Aurora Salmon Kibble',
            'slug' => 'aurora-salmon-kibble',
            'sku' => 'SKU-AUR-A',
            'price_minor' => 4500,
            'cost_price_minor' => 2100,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_published' => true,
        ]);
        Product::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'product_category_id' => $category->id,
            'name' => 'Aurora South Toy',
            'slug' => 'aurora-south-toy',
            'sku' => 'SKU-AUR-B',
            'price_minor' => 2500,
            'cost_price_minor' => 1100,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_published' => true,
        ]);

        $orderA = Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'user_id' => $customerA->id,
            'order_number' => 'PH-AUR-101',
            'customer_name' => 'Aurora North',
            'customer_email' => 'secret-aurora@example.test',
            'customer_phone' => '01711000111',
            'shipping_address' => 'Hidden Address 1',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 4500,
            'delivery_fee_minor' => 0,
            'total_minor' => 4500,
            'sales_channel' => SalesChannel::Online,
        ]);
        Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'user_id' => $customerB->id,
            'order_number' => 'PH-AUR-202',
            'customer_name' => 'Aurora South',
            'customer_email' => 'secret-aurorab@example.test',
            'customer_phone' => '01722000222',
            'shipping_address' => 'Hidden Address 2',
            'shipping_city' => 'Chattogram',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 2500,
            'delivery_fee_minor' => 0,
            'total_minor' => 2500,
            'sales_channel' => SalesChannel::Online,
        ]);

        $this->actingAs($employeeA1);
        $posOrderA1 = Order::query()->forceCreate([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'user_id' => $customerA->id,
            'order_number' => 'PH-AUR-POS-1',
            'customer_name' => 'Aurora Walkin 1',
            'customer_email' => 'walkin1@example.test',
            'customer_phone' => '01800000111',
            'shipping_address' => 'Desk',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 3200,
            'delivery_fee_minor' => 0,
            'total_minor' => 3200,
            'sales_channel' => SalesChannel::PointOfSale,
        ]);

        $this->actingAs($employeeA2);
        Order::query()->forceCreate([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'user_id' => $customerA->id,
            'order_number' => 'PH-AUR-POS-2',
            'customer_name' => 'Aurora Walkin 2',
            'customer_email' => 'walkin2@example.test',
            'customer_phone' => '01800000222',
            'shipping_address' => 'Desk',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 4200,
            'delivery_fee_minor' => 0,
            'total_minor' => 4200,
            'sales_channel' => SalesChannel::PointOfSale,
        ]);

        $petCategory = PetCategory::query()->create([
            'name' => 'Cats',
            'slug' => 'cats',
            'is_active' => true,
        ]);

        $publishedListing = PetListing::query()->create([
            'seller_id' => $activeSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Persian Kitten',
            'description' => 'Friendly kitten',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::Published,
        ]);
        PetListing::query()->create([
            'seller_id' => $activeSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Draft Kitten',
            'description' => 'Unpublished draft',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::Draft,
        ]);
        PetListing::query()->create([
            'seller_id' => $activeSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Pending Kitten',
            'description' => 'Pending review listing',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::PendingReview,
        ]);
        PetListing::query()->create([
            'seller_id' => $activeSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Rejected Kitten',
            'description' => 'Rejected listing',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::Rejected,
        ]);
        PetListing::query()->create([
            'seller_id' => $activeSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Paused Kitten',
            'description' => 'Paused listing',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::Paused,
        ]);
        PetListing::query()->create([
            'seller_id' => $activeSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Removed Kitten',
            'description' => 'Removed listing',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::Removed,
        ]);
        PetListing::query()->create([
            'seller_id' => $suspendedSeller->id,
            'pet_category_id' => $petCategory->id,
            'title' => 'Aurora Suspended Listing',
            'description' => 'Suspended seller listing',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 150000,
            'location' => 'Sylhet',
            'status' => PetListingStatus::Published,
        ]);

        // 1. Shop Owner: searches company-wide orders, products, customers (+ admin listings/sellers)
        $this->actingAs($owner);
        $ownerResp = $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertOk();
        $ownerJson = $ownerResp->json();
        $ownerContent = $ownerResp->getContent();
        $this->assertStringNotContainsString('cost_price_minor', (string) $ownerContent);
        $this->assertStringNotContainsString('secret-aurora@example.test', (string) $ownerContent);
        $this->assertStringNotContainsString('Hidden Address 1', (string) $ownerContent);
        $this->assertStringNotContainsString('seller-private@example.test', (string) $ownerContent);

        $ownerGroups = collect($ownerJson['groups'])->keyBy('key');
        $this->assertTrue($ownerGroups->has('orders'));
        $this->assertTrue($ownerGroups->has('products'));
        $this->assertTrue($ownerGroups->has('customers'));
        $this->assertCount(4, $ownerGroups->get('orders')['items']);
        $this->assertCount(2, $ownerGroups->get('products')['items']);

        // Direct URL check on Owner search results
        foreach ($ownerGroups as $group) {
            foreach ($group['items'] as $item) {
                $this->get($item['url'])->assertOk();
            }
        }

        // 2. Secondary Platform Admin: platform listings & active sellers ONLY (never Shop Owner orders, products, or business customers)
        $this->actingAs($secondaryAdmin);
        $adminResp = $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertOk();
        $adminGroups = collect($adminResp->json('groups'))->keyBy('key');
        $this->assertFalse($adminGroups->has('orders'));
        $this->assertFalse($adminGroups->has('products'));
        $this->assertFalse($adminGroups->has('customers'));
        $this->assertTrue($adminGroups->has('listings'));
        $this->assertTrue($adminGroups->has('sellers'));
        $this->assertSame([$publishedListing->id], collect($adminGroups->get('listings')['items'])->pluck('id')->all());
        $this->assertSame([$activeSeller->id], collect($adminGroups->get('sellers')['items'])->pluck('id')->all());
        $this->assertStringNotContainsString('Aurora Draft Kitten', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('Aurora Pending Kitten', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('Aurora Rejected Kitten', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('Aurora Paused Kitten', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('Aurora Removed Kitten', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('Aurora Suspended Listing', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('Aurora Suspended Seller', (string) $adminResp->getContent());
        $this->assertStringNotContainsString('seller-private@example.test', (string) $adminResp->getContent());

        foreach ($adminGroups as $group) {
            foreach ($group['items'] as $item) {
                $this->get($item['url'])->assertOk();
            }
        }
        $this->get(route('admin.customers.index'))->assertForbidden();
        $this->get(route('admin.orders.show', $orderA))->assertNotFound();

        // Identifier lookup: PH-LST-{id}, PH-SEL-{id}, PH-CUS-{id}
        $this->getJson(route('admin.search', ['q' => 'PH-LST-'.$publishedListing->id]))
            ->assertOk()
            ->assertJsonPath('groups.0.items.0.id', $publishedListing->id);
        $this->getJson(route('admin.search', ['q' => 'PH-SEL-'.$activeSeller->id]))
            ->assertOk()
            ->assertJsonPath('groups.0.items.0.id', $activeSeller->id);

        // 3. Branch Manager A: strict Branch A isolation across orders, products, customers; no marketplace/sellers
        $this->actingAs($managerA);
        $managerResp = $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertOk();
        $managerGroups = collect($managerResp->json('groups'))->keyBy('key');
        $this->assertFalse($managerGroups->has('listings'));
        $this->assertFalse($managerGroups->has('sellers'));
        $this->assertSame([$productA->id], collect($managerGroups->get('products')['items'])->pluck('id')->all());
        $this->assertSame([$customerA->id], collect($managerGroups->get('customers')['items'])->pluck('id')->all());
        $managerOrderIds = collect($managerGroups->get('orders')['items'])->pluck('id')->all();
        $this->assertContains($orderA->id, $managerOrderIds);
        $this->assertStringNotContainsString('PH-AUR-202', (string) $managerResp->getContent());
        $this->assertStringNotContainsString('SKU-AUR-B', (string) $managerResp->getContent());
        $this->assertStringNotContainsString('Aurora South', (string) $managerResp->getContent());

        foreach ($managerGroups as $group) {
            foreach ($group['items'] as $item) {
                $this->get($item['url'])->assertOk();
            }
        }

        // 4. Employee Seller A1: ONLY own POS orders linking to sales-desk receipt
        $this->actingAs($employeeA1);
        $empResp = $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertOk();
        $empGroups = collect($empResp->json('groups'))->keyBy('key');
        $this->assertSame(['orders'], $empGroups->keys()->all());
        $this->assertSame([$posOrderA1->id], collect($empGroups->get('orders')['items'])->pluck('id')->all());
        $this->assertStringNotContainsString('PH-AUR-POS-2', (string) $empResp->getContent());
        $this->assertStringNotContainsString('PH-AUR-101', (string) $empResp->getContent());
        $this->get($empGroups->get('orders')['items'][0]['url'])->assertOk();

        // 5. Inactive membership & inactive branch fail-closed
        $employeeMembershipA1->update(['is_active' => false]);
        $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertForbidden();

        $this->actingAs($managerA);
        $managerMembershipA->update(['is_active' => false]);
        $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertForbidden();

        $managerMembershipA->update(['is_active' => true]);
        $branchA->update(['is_active' => false]);
        $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertForbidden();

        // 6. Marketplace Seller and Customer denied
        $this->actingAs($activeSeller);
        $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertForbidden();

        $this->actingAs($customerA);
        $this->getJson(route('admin.search', ['q' => 'Aurora']))->assertForbidden();
    }

    public function test_global_search_validation_limits_and_identifier_matching(): void
    {
        $company = $this->resetCompanyFixture();
        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Limit Branch',
            'code' => 'LIM-1',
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

        $this->actingAs($owner);
        $category = ProductCategory::query()->create([
            'company_id' => $company->id,
            'name' => 'Limit Category',
            'slug' => 'limit-category',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 7; $i++) {
            Product::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'product_category_id' => $category->id,
                'name' => 'BatchLimit Item '.$i,
                'slug' => 'batchlimit-item-'.$i,
                'sku' => 'LIM-SKU-'.$i,
                'price_minor' => 1000,
                'stock_quantity' => 5,
                'low_stock_threshold' => 1,
                'is_published' => true,
            ]);
        }

        // Empty and < 2 char queries return empty groups safely
        $this->getJson(route('admin.search', ['q' => '']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('groups', []);

        $this->getJson(route('admin.search', ['q' => 'B']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('groups', []);

        // Overlong query fails validation cleanly (422)
        $this->getJson(route('admin.search', ['q' => str_repeat('a', AdminGlobalSearchService::MAX_QUERY_LENGTH + 5)]))
            ->assertUnprocessable();

        // Category limit enforced at PER_CATEGORY_LIMIT (5)
        $limitResp = $this->getJson(route('admin.search', ['q' => 'BatchLimit']))->assertOk();
        $this->assertCount(AdminGlobalSearchService::PER_CATEGORY_LIMIT, $limitResp->json('groups.0.items'));

        // Category name & SKU matching
        $this->getJson(route('admin.search', ['q' => 'LIM-SKU-7']))
            ->assertOk()
            ->assertJsonPath('groups.0.items.0.title', 'BatchLimit Item 7');

        $this->getJson(route('admin.search', ['q' => 'Limit Category']))
            ->assertOk()
            ->assertJsonCount(AdminGlobalSearchService::PER_CATEGORY_LIMIT, 'groups.0.items');
    }
}
