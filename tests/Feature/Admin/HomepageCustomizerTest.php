<?php

namespace Tests\Feature\Admin;

use App\Enums\SalesChannel;
use App\Facades\Settings;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class HomepageCustomizerTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    public function test_admin_can_update_homepage_customizer_settings(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->put(route('admin.homepage.update'), [
            'hero_headline' => 'Find Your True Lifelong Companion Today',
            'hero_supporting' => 'Hand-curated single shop supplies and verified adoption listings.',
            'cta_primary_label' => 'Browse Pets Now',
            'cta_primary_url' => '#find-pets',
            'cta_secondary_label' => 'Explore Shop Catalog',
            'cta_secondary_url' => '#pet-shop',
            'cta_adoption_label' => 'Adopt a Shelter Pet',
            'cta_adoption_url' => '#adoption-rescue',
            'announcement_enabled' => '1',
            'announcement_text' => 'Spring adoption event: zero adoption fees this weekend!',
            'section_categories_visible' => '1',
            'section_marketplace_visible' => '1',
            'section_shop_visible' => '1',
            'section_adoption_visible' => '1',
            'section_breeds_visible' => '0', // Hide breeds section
            'section_how_it_works_visible' => '1',
            'section_trust_safety_visible' => '1',
        ]);

        $response->assertRedirect(route('admin.homepage.index'));
        $response->assertSessionHas('success');

        // Check settings stored
        $this->assertSame('Find Your True Lifelong Companion Today', Settings::get('homepage.hero_headline'));
        $this->assertFalse(Settings::get('homepage.section_breeds_visible'));

        // Check homepage output
        $homeResponse = $this->get(route('public.home'));
        $homeResponse->assertOk()
            ->assertSee('Find Your True Lifelong Companion Today')
            ->assertSee('Browse Pets Now')
            ->assertSee('Spring adoption event: zero adoption fees this weekend!')
            ->assertDontSee('Curated Breed Spotlights • Encyclopedia Preview');
    }

    public function test_admin_can_save_draft_and_isolate_from_public(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        // 1. Initial live content
        Settings::set('homepage.hero_headline', 'Original Live Headline');

        // 2. Admin saves draft
        $response = $this->actingAs($admin)->post(route('admin.homepage.draft'), [
            'hero_headline' => 'Staged Draft Headline That Is Not Live',
            'hero_supporting' => 'Draft supporting description text',
            'cta_primary_label' => 'Draft Primary',
            'cta_primary_url' => '#find-pets',
            'cta_secondary_label' => 'Draft Secondary',
            'cta_secondary_url' => '#pet-shop',
            'cta_adoption_label' => 'Draft Adoption',
            'cta_adoption_url' => '#adoption-rescue',
            'announcement_enabled' => '1',
            'announcement_text' => 'Draft announcement text',
            'section_categories_visible' => '1',
            'section_marketplace_visible' => '1',
            'section_shop_visible' => '1',
            'section_adoption_visible' => '1',
            'section_breeds_visible' => '1',
            'section_how_it_works_visible' => '1',
            'section_trust_safety_visible' => '1',
        ]);

        $response->assertRedirect(route('admin.homepage.index'));
        $this->assertTrue((bool) Settings::get('homepage.draft_exists'));

        // 3. Public visitor MUST see original headline, NOT draft
        $publicResponse = $this->get(route('public.home'));
        $publicResponse->assertOk()
            ->assertSee('Original Live Headline')
            ->assertDontSee('Staged Draft Headline That Is Not Live');

        // 4. Admin can view draft in authorized preview
        $previewResponse = $this->actingAs($admin)->get(route('admin.homepage.preview'));
        $previewResponse->assertOk()
            ->assertSee('DRAFT PREVIEW MODE')
            ->assertSee('Staged Draft Headline That Is Not Live');

        // 5. Guest is denied preview access
        $this->post(route('logout'));
        $guestPreviewResponse = $this->get(route('admin.homepage.preview'));
        $guestPreviewResponse->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_publish_and_discard_draft(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        Settings::set('homepage.hero_headline', 'Old Headline');
        Settings::set('homepage.draft.hero_headline', 'New Approved Headline');
        Settings::set('homepage.draft_exists', true);

        // Discard draft first test
        $this->actingAs($admin)->post(route('admin.homepage.discard'));
        $this->assertFalse((bool) Settings::get('homepage.draft_exists'));

        // Re-stage and publish
        Settings::set('homepage.draft.hero_headline', 'Published Headline');
        Settings::set('homepage.draft_exists', true);

        $publishResponse = $this->actingAs($admin)->post(route('admin.homepage.publish'));
        $publishResponse->assertRedirect(route('admin.homepage.index'));

        $this->assertFalse((bool) Settings::get('homepage.draft_exists'));
        $this->assertSame('Published Headline', Settings::get('homepage.hero_headline'));

        // Public visitor now sees the published headline
        $homeResponse = $this->get(route('public.home'));
        $homeResponse->assertOk()->assertSee('Published Headline');
    }

    public function test_admin_homepage_preview_renders_published_products_with_online_display_pricing(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        $activeCategory = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Preview Category',
            'slug' => 'preview-category-'.strtolower(Str::random(5)),
            'is_active' => true,
        ]);
        $inactiveCategory = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Inactive Preview Category',
            'slug' => 'inactive-preview-cat-'.strtolower(Str::random(5)),
            'is_active' => false,
        ]);
        $branch = Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Preview Branch',
            'code' => 'PREV-'.strtoupper(Str::random(5)),
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        $featured = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $activeCategory->id,
            'name' => 'Preview Online Kibble',
            'slug' => 'preview-kibble',
            'sku' => 'PREV-KIBBLE',
            'price_minor' => 4000,
            'sale_price_minor' => 3600,
            'stock_quantity' => 10,
            'is_published' => true,
            'is_featured' => true,
        ]);

        $branchBound = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'product_category_id' => $activeCategory->id,
            'name' => 'Preview Branch Bowl',
            'slug' => 'preview-branch-bowl',
            'sku' => 'PREV-BOWL',
            'price_minor' => 3000,
            'stock_quantity' => 5,
            'is_published' => true,
            'is_featured' => false,
        ]);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $branchBound->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'price_minor' => 2400,
            'currency' => $branchBound->currency,
        ]);

        Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $inactiveCategory->id,
            'name' => 'Hidden Inactive Cat Item',
            'slug' => 'hidden-inactive-cat',
            'sku' => 'PREV-INACTIVE',
            'price_minor' => 1200,
            'stock_quantity' => 3,
            'is_published' => true,
        ]);
        Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $activeCategory->id,
            'name' => 'Hidden Draft Product',
            'slug' => 'hidden-draft-product',
            'sku' => 'PREV-DRAFT',
            'price_minor' => 1200,
            'stock_quantity' => 3,
            'is_published' => false,
        ]);
        $archived = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $activeCategory->id,
            'name' => 'Hidden Archived Product',
            'slug' => 'hidden-archived-product',
            'sku' => 'PREV-ARCHIVED',
            'price_minor' => 1200,
            'stock_quantity' => 3,
            'is_published' => true,
        ]);
        $archived->forceFill(['archived_at' => now()->subMinute()])->save();

        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Preview Online $4 Off',
            'discount_type' => 'fixed',
            'discount_value' => 400,
            'minimum_purchase_minor' => 0,
            'priority' => 10,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $featured->currency,
        ])->products()->attach($featured->id);

        auth()->logout();

        Settings::set('homepage.hero_headline', 'Live Baseline Headline');
        Settings::set('homepage.draft.hero_headline', 'Draft Preview Headline');
        Settings::set('homepage.draft_exists', true);

        $preview = $this->actingAs($admin)->get(route('admin.homepage.preview'));

        $preview->assertOk()
            ->assertSee('DRAFT PREVIEW MODE')
            ->assertSee('Draft Preview Headline')
            ->assertSee('Preview Online Kibble')
            ->assertSee('USD 32.00')
            ->assertSee('USD 40.00')
            ->assertSee('Preview Online $4 Off applied')
            ->assertSee('Preview Branch Bowl')
            ->assertSee('USD 24.00')
            ->assertSee('USD 30.00')
            ->assertDontSee('Hidden Inactive Cat Item')
            ->assertDontSee('Hidden Draft Product')
            ->assertDontSee('Hidden Archived Product');

        $expected = app(PricingService::class)->resolveDisplayPricing(collect([$featured, $branchBound]), SalesChannel::Online);
        $this->assertSame(3200, $expected[$featured->id]['effective_unit_minor']);
        $this->assertSame(2400, $expected[$branchBound->id]['effective_unit_minor']);
    }
}
