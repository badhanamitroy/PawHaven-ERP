<?php

namespace Tests\Feature\Admin;

use App\Enums\SalesChannel;
use App\Models\AdminAuditLog;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\PricingService;
use App\Services\ProductCategoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class ProductCatalogueFoundationTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $this->owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($this->owner, 'owner');
    }

    public function test_category_hierarchy_creation_relationships_and_zero_n_plus_one_tree(): void
    {
        Storage::fake('public');

        $this->actingAs($this->owner)->post(route('admin.categories.store'), [
            'name' => 'Dog Supplies',
            'description' => 'All dog essentials',
            'order' => 1,
            'is_active' => '1',
            'meta_title' => 'Dog Supplies | PawHaven',
            'meta_description' => 'Quality dog food, toys, and accessories.',
            'image' => UploadedFile::fake()->createWithContent(
                'dogs.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
            ),
        ])->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();

        $parent = ProductCategory::query()->where('name', 'Dog Supplies')->firstOrFail();
        $this->assertNull($parent->parent_id);
        $this->assertNotNull($parent->image_path);
        $this->assertSame('Dog Supplies | PawHaven', $parent->meta_title);

        $this->actingAs($this->owner)->post(route('admin.categories.store'), [
            'name' => 'Dry Kibble',
            'parent_id' => $parent->id,
            'order' => 1,
            'is_active' => '1',
        ])->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();

        $child = ProductCategory::query()->where('name', 'Dry Kibble')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_id);
        $this->assertTrue($child->parent->is($parent));
        $this->assertTrue($parent->children->contains($child));

        // Warm up schema/membership caches, then verify zero N+1 on product_categories.
        app(ProductCategoryService::class)->orderedTree($this->company->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $tree = app(ProductCategoryService::class)->orderedTree($this->company->id);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(2, $tree);
        $this->assertSame(0, $tree[0]['depth']);
        $this->assertSame(1, $tree[1]['depth']);
        $categoryQueries = array_filter(
            $queries,
            fn (array $q): bool => str_starts_with(strtolower(trim($q['query'])), 'select')
                && str_contains($q['query'], 'from "product_categories"')
        );
        $this->assertCount(1, $categoryQueries);
    }

    public function test_category_hierarchy_rejects_self_parent_cycles_max_depth_cross_company_and_unsafe_delete(): void
    {
        $service = app(ProductCategoryService::class);
        $this->actingAs($this->owner);

        $root = $service->create($this->owner, ['name' => 'Root Cat', 'is_active' => true]);
        $child = $service->create($this->owner, ['name' => 'Child Cat', 'parent_id' => $root->id, 'is_active' => true]);
        $grandchild = $service->create($this->owner, ['name' => 'Grandchild Cat', 'parent_id' => $child->id, 'is_active' => true]);

        // Self-parent rejected
        try {
            $service->update($this->owner, $root, ['name' => 'Root Cat', 'parent_id' => $root->id, 'is_active' => true]);
            $this->fail('Self-parent must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        // Descendant cycle rejected (root -> grandchild)
        try {
            $service->update($this->owner, $root, ['name' => 'Root Cat', 'parent_id' => $grandchild->id, 'is_active' => true]);
            $this->fail('Descendant cycle must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        // Exceeding MAX_DEPTH (4th level) rejected
        try {
            $service->create($this->owner, ['name' => 'Too Deep', 'parent_id' => $grandchild->id, 'is_active' => true]);
            $this->fail('Exceeding max depth must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        // Inactive parent rejected for active child
        $inactiveParent = $service->create($this->owner, ['name' => 'Inactive Parent', 'is_active' => false]);
        try {
            $service->create($this->owner, ['name' => 'Active Child', 'parent_id' => $inactiveParent->id, 'is_active' => true]);
            $this->fail('Active child under inactive parent must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        // Invalid / non-company parent rejected
        try {
            $service->create($this->owner, ['name' => 'Invalid Parent Child', 'parent_id' => 999999, 'is_active' => true]);
            $this->fail('Invalid or cross-company parent must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        // Hard delete blocked when category has children, deactivation allowed
        $this->actingAs($this->owner)
            ->delete(route('admin.categories.destroy', $root))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('product_categories', ['id' => $root->id]);

        $service->update($this->owner, $grandchild, ['name' => 'Grandchild Cat', 'parent_id' => $child->id, 'is_active' => false]);
        $this->assertFalse($grandchild->fresh()->is_active);
    }

    public function test_product_metadata_tax_and_physical_fields_store_validate_and_preserve_pricing(): void
    {
        $category = ProductCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Nutrition',
            'slug' => 'nutrition',
            'is_active' => true,
        ]);

        // Reject invalid tax_rate_bps (>10000) and negative weight
        $this->actingAs($this->owner)->post(route('admin.products.store'), [
            'name' => 'Invalid Tax Product',
            'product_category_id' => $category->id,
            'sku' => 'INV-TAX-1',
            'price' => '25.00',
            'tax_rate_bps' => 10001,
            'weight_grams' => -5,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
        ])->assertSessionHasErrors(['tax_rate_bps', 'weight_grams']);

        // Store complete metadata
        $this->actingAs($this->owner)->post(route('admin.products.store'), [
            'name' => 'Salmon Kibble 5kg',
            'product_category_id' => $category->id,
            'sku' => 'SALMON-5KG',
            'short_description' => 'High-protein salmon kibble for adult dogs.',
            'description' => 'Complete balanced nutrition.',
            'brand' => 'PawHaven Naturals',
            'product_type' => 'Dry Food',
            'price' => '45.00',
            'sale_price' => '40.00',
            'cost_price' => '22.50',
            'tax_rate_bps' => 750,
            'stock_quantity' => 30,
            'low_stock_threshold' => 5,
            'is_published' => '1',
            'is_physical' => '1',
            'weight_grams' => 5000,
            'length_mm' => 400,
            'width_mm' => 250,
            'height_mm' => 100,
            'meta_title' => 'Salmon Kibble 5kg | PawHaven',
            'meta_description' => 'Premium salmon kibble.',
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'SALMON-5KG')->firstOrFail();
        $this->assertSame('High-protein salmon kibble for adult dogs.', $product->short_description);
        $this->assertSame('PawHaven Naturals', $product->brand);
        $this->assertSame('Dry Food', $product->product_type);
        $this->assertSame(750, $product->tax_rate_bps);
        $this->assertTrue($product->is_physical);
        $this->assertSame(5000, $product->weight_grams);
        $this->assertSame(400, $product->length_mm);
        $this->assertSame(250, $product->width_mm);
        $this->assertSame(100, $product->height_mm);
        $this->assertSame('Salmon Kibble 5kg | PawHaven', $product->meta_title);
        $this->assertSame(2250, $product->ownerCostPriceMinor($this->owner));

        // PricingService totals remain unchanged (tax calculation deferred)
        $quote = app(PricingService::class)->quote([$product->id => 2], SalesChannel::Online);
        $this->assertSame(8000, $quote['subtotal_minor']);
        $this->assertSame(0, $quote['promotion_discount_minor']);
        $this->assertSame(0, $quote['coupon_discount_minor']);

        // Update to non-physical clears physical dimensions cleanly
        $this->actingAs($this->owner)->put(route('admin.products.update', $product), [
            'name' => 'Digital Care Guide',
            'product_category_id' => $category->id,
            'sku' => 'SALMON-5KG',
            'price' => '45.00',
            'sale_price' => '40.00',
            'cost_price' => '18.00',
            'tax_rate_bps' => 1000,
            'stock_quantity' => 30,
            'low_stock_threshold' => 5,
            'is_published' => '1',
            'is_physical' => '0',
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertFalse($product->is_physical);
        $this->assertNull($product->weight_grams);
        $this->assertSame(1000, $product->tax_rate_bps);
        $this->assertSame(1800, $product->ownerCostPriceMinor($this->owner));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'product.update']);
    }

    public function test_cost_price_is_hidden_from_serialization_mass_assignment_and_non_owners(): void
    {
        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Main Branch',
            'code' => 'MAIN-01',
            'address' => '123 St',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);

        $category = ProductCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Accessories',
            'slug' => 'accessories',
            'is_active' => true,
        ]);

        // Mass-assignment cannot set cost_price_minor
        $this->actingAs($this->owner);
        $product = Product::create([
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'product_category_id' => $category->id,
            'name' => 'Leather Collar',
            'slug' => 'leather-collar',
            'sku' => 'COL-001',
            'price_minor' => 2000,
            'cost_price_minor' => 9999,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_published' => true,
        ]);
        $this->assertNull($product->fresh()->ownerCostPriceMinor($this->owner));

        $product->setOwnerCostPriceMinor($this->owner, 950)->save();

        // Serialization never exposes cost_price_minor
        $array = $product->fresh()->toArray();
        $this->assertArrayNotHasKey('cost_price_minor', $array);
        $this->assertStringNotContainsString('cost_price_minor', $product->fresh()->toJson());

        // Owner sees cost price on edit page
        $this->actingAs($this->owner)
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('Owner Cost Price')
            ->assertSee('9.50');

        // Branch Manager, Employee Seller, Marketplace Seller, Customer cannot access or mutate cost price
        $manager = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);
        $employeeSeller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $employeeSeller->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);
        $marketplaceSeller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        foreach ([$manager, $employeeSeller, $marketplaceSeller, $customer] as $unauthorized) {
            try {
                $product->ownerCostPriceMinor($unauthorized);
                $this->fail('Unauthorized user must not read cost price.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }

            $this->actingAs($unauthorized)
                ->post(route('admin.products.store'), [
                    'name' => 'Hack Product',
                    'product_category_id' => $category->id,
                    'sku' => 'HACK-1',
                    'price' => '10.00',
                    'cost_price' => '1.00',
                    'stock_quantity' => 1,
                    'low_stock_threshold' => 1,
                ])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->put(route('admin.products.update', $product), [
                    'name' => 'Hack Update',
                    'product_category_id' => $category->id,
                    'sku' => $product->sku,
                    'price' => '20.00',
                    'cost_price' => '1.00',
                    'stock_quantity' => 10,
                    'low_stock_threshold' => 2,
                ])
                ->assertForbidden();
        }
    }

    public function test_audit_log_redacts_raw_cost_price_values_from_branch_managers(): void
    {
        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Audit Branch',
            'code' => 'AUD-01',
            'address' => '1 Audit Way',
            'city' => 'Dhaka',
            'is_active' => true,
        ]);
        $category = ProductCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Audit Cat',
            'slug' => 'audit-cat',
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)->post(route('admin.products.store'), [
            'name' => 'Audited Kibble',
            'product_category_id' => $category->id,
            'branch_id' => $branch->id,
            'sku' => 'AUD-KIB-1',
            'price' => '50.00',
            'cost_price' => '31.25',
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_published' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('sku', 'AUD-KIB-1')->firstOrFail();

        $this->actingAs($this->owner)->put(route('admin.products.update', $product), [
            'name' => 'Audited Kibble',
            'product_category_id' => $category->id,
            'branch_id' => $branch->id,
            'sku' => 'AUD-KIB-1',
            'price' => '50.00',
            'cost_price' => '29.75',
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_published' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $logs = AdminAuditLog::query()->withoutGlobalScopes()->whereIn('action', ['product.create', 'product.update'])->get();
        $this->assertCount(2, $logs);

        foreach ($logs as $log) {
            $payload = $log->payload ?? [];
            $this->assertTrue((bool) ($payload['cost_price_updated'] ?? false));
            $this->assertArrayNotHasKey('cost_price_minor', $payload);
            $this->assertArrayNotHasKey('old_cost_price_minor', $payload);
            $this->assertArrayNotHasKey('new_cost_price_minor', $payload);
        }

        $manager = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $this->actingAs($manager)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertDontSee('3125')
            ->assertDontSee('2975');
    }

    public function test_category_image_upload_replacement_removal_and_failure_cleanup(): void
    {
        Storage::fake('public');
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        // 1. Upload on create
        $this->actingAs($this->owner)->post(route('admin.categories.store'), [
            'name' => 'Cat Toys',
            'is_active' => '1',
            'image' => UploadedFile::fake()->createWithContent('first.png', $pngBytes),
        ])->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();

        $category = ProductCategory::query()->where('name', 'Cat Toys')->firstOrFail();
        $firstRelative = ltrim(str_replace('/storage/', '', (string) $category->image_path), '/');
        Storage::disk('public')->assertExists($firstRelative);

        // 2. Replace on update
        $this->actingAs($this->owner)->put(route('admin.categories.update', $category), [
            'name' => 'Cat Toys',
            'is_active' => '1',
            'image' => UploadedFile::fake()->createWithContent('second.png', $pngBytes),
        ])->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();

        $category->refresh();
        $secondRelative = ltrim(str_replace('/storage/', '', (string) $category->image_path), '/');
        $this->assertNotSame($firstRelative, $secondRelative);
        Storage::disk('public')->assertMissing($firstRelative);
        Storage::disk('public')->assertExists($secondRelative);

        // 3. Failed transaction cleans up newly uploaded file & preserves existing image
        try {
            app(ProductCategoryService::class)->update(
                $this->owner,
                $category,
                ['name' => 'Cat Toys', 'parent_id' => $category->id, 'is_active' => true],
                UploadedFile::fake()->createWithContent('orphan.png', $pngBytes),
            );
            $this->fail('Self-parent update must fail.');
        } catch (ValidationException) {
            $this->assertSame($secondRelative, ltrim(str_replace('/storage/', '', (string) $category->fresh()->image_path), '/'));
            Storage::disk('public')->assertExists($secondRelative);
            $this->assertCount(1, Storage::disk('public')->files('categories'));
        }

        // 4. Remove image
        $this->actingAs($this->owner)->put(route('admin.categories.update', $category), [
            'name' => 'Cat Toys',
            'is_active' => '1',
            'remove_image' => '1',
        ])->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();

        $this->assertNull($category->fresh()->image_path);
        Storage::disk('public')->assertMissing($secondRelative);

        // 5. Failed old-file cleanup does not corrupt saved category record
        $this->actingAs($this->owner)->put(route('admin.categories.update', $category), [
            'name' => 'Cat Toys',
            'is_active' => '1',
            'image' => UploadedFile::fake()->createWithContent('third.png', $pngBytes),
        ])->assertRedirect(route('admin.categories.index'));
        $thirdUrl = (string) $category->fresh()->image_path;

        $mockDisk = \Mockery::mock();
        $mockDisk->shouldReceive('exists')->andReturn(true);
        $mockDisk->shouldReceive('delete')->andThrow(new \RuntimeException('Disk delete error'));
        Storage::shouldReceive('disk')->with('public')->andReturn($mockDisk);

        $updated = app(ProductCategoryService::class)->update(
            $this->owner,
            $category->fresh(),
            ['name' => 'Cat Toys Updated', 'is_active' => true],
            null,
            true,
        );

        $this->assertSame('Cat Toys Updated', $updated->name);
        $this->assertNull($updated->image_path);
        $this->assertNotSame($thirdUrl, $updated->image_path);
    }

    public function test_category_delete_ui_guard_and_server_rejection_for_parents_products_and_empty_categories(): void
    {
        $service = app(ProductCategoryService::class);
        $this->actingAs($this->owner);

        $parentWithChild = $service->create($this->owner, ['name' => 'Parent With Child', 'is_active' => true]);
        $child = $service->create($this->owner, ['name' => 'Child Category', 'parent_id' => $parentWithChild->id, 'is_active' => true]);

        $catWithProduct = $service->create($this->owner, ['name' => 'Category With Product', 'is_active' => true]);
        Product::create([
            'company_id' => $this->company->id,
            'product_category_id' => $catWithProduct->id,
            'name' => 'Test Kibble',
            'slug' => 'test-kibble-guard',
            'sku' => 'GUARD-KIB-1',
            'price_minor' => 1500,
            'stock_quantity' => 5,
            'low_stock_threshold' => 1,
            'is_published' => true,
        ]);

        $emptyCategory = $service->create($this->owner, ['name' => 'Empty Deletable Category', 'is_active' => true]);

        $response = $this->actingAs($this->owner)->get(route('admin.categories.index'));
        $response->assertOk();

        // Parent with child & category with product must NOT have an actionable delete button.
        $response->assertDontSee("Delete category \\'Parent With Child\\'", false);
        $response->assertDontSee("Delete category \\'Category With Product\\'", false);
        $response->assertSee('In use');

        // Empty category (and leaf child without products) MUST have an actionable delete button.
        $response->assertSee("Delete category \\'Empty Deletable Category\\'", false);
        $response->assertSee("Delete category \\'Child Category\\'", false);

        // Server-side delete rejection for parent with child & category with product.
        $this->actingAs($this->owner)
            ->delete(route('admin.categories.destroy', $parentWithChild))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('product_categories', ['id' => $parentWithChild->id]);

        $this->actingAs($this->owner)
            ->delete(route('admin.categories.destroy', $catWithProduct))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('product_categories', ['id' => $catWithProduct->id]);

        // Empty category deletes cleanly.
        $this->actingAs($this->owner)
            ->delete(route('admin.categories.destroy', $emptyCategory))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('product_categories', ['id' => $emptyCategory->id]);
    }
}
