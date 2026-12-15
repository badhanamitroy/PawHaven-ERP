<?php

namespace Tests\Feature;

use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Enums\SalesChannel;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\Breed;
use App\Models\Company;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    public function test_homepage_loads_successfully_with_pawhaven_brand_and_tagline(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('PawHaven')
            ->assertSee('Find Pets. Give Hope. Shop with Love.')
            ->assertSee('Your next best friend is waiting.')
            ->assertSee('Discover pets, shop food and accessories, and help animals find loving homes—all in one place.')
            ->assertSee('Explore Pets')
            ->assertSee('Shop Pet Supplies')
            ->assertSee('Explore Adoption')
            ->assertSee('Community')
            ->assertSee('Shopping Cart')
            ->assertSee('Browse by Pet Category')
            ->assertSee('Meet your future companion')
            ->assertSee('Every pet deserves a safe place to call home.')
            ->assertSee('Get to know your perfect match')
            ->assertSee('Everything your companion needs')
            ->assertSee('How PawHaven Works')
            ->assertSee('Built on Trust, Care & Community');
    }

    public function test_homepage_renders_green_logo_in_header_and_white_logo_in_footer(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('PawHeaven-Green-logo.png')
            ->assertSee('PawHeaven-White-logo.png');
    }

    public function test_homepage_shows_empty_state_when_no_published_listings_exist(): void
    {
        // Even if an unpublished listing exists
        PetListing::factory()->create(['status' => PetListingStatus::Draft]);
        PetListing::factory()->create(['status' => PetListingStatus::PendingReview]);

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Explore Marketplace')
            ->assertDontSee('Draft');
    }

    public function test_homepage_displays_only_published_listings_with_details_and_contact(): void
    {
        $category = PetCategory::factory()->create(['name' => 'Dogs']);
        $breed = Breed::factory()->create(['pet_category_id' => $category->id, 'name' => 'Golden Retriever']);

        $published = PetListing::factory()->create([
            'pet_category_id' => $category->id,
            'breed_id' => $breed->id,
            'title' => 'Friendly Golden Companion',
            'status' => PetListingStatus::Published,
            'listing_type' => PetListingType::Sale,
            'price_minor' => 25000,
            'location' => 'Seattle, WA',
        ]);

        $draft = PetListing::factory()->create([
            'title' => 'Hidden Secret Dog',
            'status' => PetListingStatus::Draft,
        ]);

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Friendly Golden Companion')
            ->assertSee('USD 250.00')
            ->assertSee('Available')
            ->assertSee('Seattle, WA')
            ->assertSee('View Listing & Contact Seller')
            ->assertDontSee('Hidden Secret Dog')
            ->assertDontSee('New pet listings are being prepared');
    }

    public function test_homepage_displays_pet_shop_and_single_store_governance(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Official PawHaven Store')
            ->assertSee('Everything your companion needs')
            ->assertSee('Food & Treats')
            ->assertSee('Toys & Enrichment')
            ->assertSee('Happy Puppy Toy Collection')
            ->assertSee('Colorful Cat Collar Collection')
            ->assertSee('Premium Cat Food — Chicken Flavor, 1.5 kg')
            ->assertSee('Premium Aquarium Fish Food — 100 g')
            ->assertSee('Chicken and Vegetables Feast')
            ->assertSee('No published shop products are currently listed.')
            ->assertSee('Centrally Managed PawHaven Store')
            ->assertSee('sole provider and retailer for pet products');
    }

    public function test_homepage_displays_adoption_community_and_breed_preview(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Shelter & Rescue Network')
            ->assertSee('Gentle Rehoming Service')
            ->assertSee('Lost & Found Community')
            ->assertSee('Foster & Volunteer Network')
            ->assertSee('Curated Breed Spotlights • Encyclopedia Preview')
            ->assertSee('Golden Retriever')
            ->assertSee('British Shorthair');
    }

    public function test_homepage_displays_authentication_state_for_guests_and_users(): void
    {
        $guestResponse = $this->get(route('home'));
        $guestResponse->assertOk()
            ->assertSee('Log In')
            ->assertSee('Sign Up')
            ->assertDontSee('Dashboard');

        $user = User::factory()->create();
        $rootResponse = $this->actingAs($user)->get(route('home'));
        $rootResponse->assertRedirect(route('dashboard'));

        $userResponse = $this->actingAs($user)->get(route('public.home'));
        $userResponse->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Log Out')
            ->assertDontSee('Sign Up');
    }

    public function test_homepage_displays_online_pricing_with_branch_promotion_and_no_pre_signed_quotes(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        $branch = Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Home Branch',
            'code' => 'HOME-'.strtoupper(Str::random(5)),
            'is_active' => true,
        ]);
        $category = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Store Supplies',
            'slug' => 'store-supplies-'.strtolower(Str::random(5)),
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        // 1. Company-wide product with sale price (unrelated branch override must NOT leak Online).
        $saleProduct = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id' => null,
            'product_category_id' => $category->id,
            'name' => 'Company Wide Salmon Meal',
            'slug' => 'company-salmon-'.strtolower(Str::random(5)),
            'sku' => 'SALMON-'.strtoupper(Str::random(5)),
            'price_minor' => 3000,
            'sale_price_minor' => 2200,
            'stock_quantity' => 5,
            'is_published' => true,
            'is_featured' => true,
        ]);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $saleProduct->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'price_minor' => 1500,
            'currency' => $saleProduct->currency,
        ]);

        // 2. Branch-bound Online product uses its own branch price + branch-compatible Online promotion.
        $branchProduct = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'product_category_id' => $category->id,
            'name' => 'Branch Leash Deluxe',
            'slug' => 'branch-leash-'.strtolower(Str::random(5)),
            'sku' => 'LEASH-'.strtoupper(Str::random(5)),
            'price_minor' => 5000,
            'stock_quantity' => 4,
            'is_published' => true,
            'is_featured' => true,
        ]);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $branchProduct->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'price_minor' => 4200,
            'currency' => $branchProduct->currency,
        ]);

        $promo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'name' => 'Home Online Special',
            'discount_type' => 'fixed',
            'discount_value' => 200,
            'minimum_purchase_minor' => 0,
            'priority' => 20,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $branchProduct->currency,
        ]);
        $promo->products()->attach([$saleProduct->id, $branchProduct->id]);

        // 3. Conditional threshold promotion (> unit price) must NOT subtract from displayed card price.
        $thresholdProduct = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id' => null,
            'product_category_id' => $category->id,
            'name' => 'Interactive Ball Set',
            'slug' => 'ball-set-'.strtolower(Str::random(5)),
            'sku' => 'BALL-'.strtoupper(Str::random(5)),
            'price_minor' => 2000,
            'stock_quantity' => 8,
            'is_published' => true,
            'is_featured' => false,
        ]);
        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Order 50 Save 20%',
            'discount_type' => 'percentage',
            'discount_value' => 2000,
            'minimum_purchase_minor' => 5000,
            'priority' => 50,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $thresholdProduct->currency,
        ])->products()->attach($thresholdProduct->id);

        auth()->logout();

        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $response = $this->actingAs($customer)->get(route('public.home'));

        $response->assertOk()
            // Sale product: USD 22.00 effective (not branch 15.00), USD 30.00 strikethrough, Save 27%.
            ->assertSee('Company Wide Salmon Meal')
            ->assertSee('USD 22.00')
            ->assertSee('USD 30.00')
            ->assertSee('Save 27%')
            ->assertDontSee('USD 15.00')
            // Branch-bound Online product: 42.00 override - 2.00 promo = USD 40.00 (base 50.00), Home Online Special applied.
            ->assertSee('Branch Leash Deluxe')
            ->assertSee('USD 40.00')
            ->assertSee('USD 50.00')
            ->assertSee('Home Online Special applied')
            // Conditional promo shown without subtracting USD 4.00.
            ->assertSee('Interactive Ball Set')
            ->assertSee('USD 20.00')
            ->assertDontSee('USD 16.00')
            ->assertSee('Order 50 Save 20% available on orders USD 50.00+')
            // Buy modal initializes without pre-signed signature / total before refreshBuyQuote().
            ->assertSee("price: '', signature: '', issuedAt: '', breakdown: ''", false);

        // Parity assertion against authoritative quote(qty=1, Online).
        $pricing = app(PricingService::class);
        $this->assertSame(2200, $pricing->quote([$saleProduct->id => 1], SalesChannel::Online)['subtotal_minor']);
        $this->assertSame(4000, $pricing->quote([$branchProduct->id => 1], SalesChannel::Online, $branch->id)['subtotal_minor']);
        $this->assertSame(2000, $pricing->quote([$thresholdProduct->id => 1], SalesChannel::Online)['subtotal_minor']);
    }

    public function test_homepage_orders_featured_products_before_newer_non_featured_and_bounds_queries(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $category = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Order Category',
            'slug' => 'order-cat-'.strtolower(Str::random(5)),
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        $olderFeatured = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $category->id,
            'name' => 'Older Featured Bed',
            'slug' => 'older-featured-bed',
            'sku' => 'FEAT-1',
            'price_minor' => 4500,
            'stock_quantity' => 3,
            'is_published' => true,
            'is_featured' => true,
        ]);
        $olderFeatured->forceFill(['created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5)])->save();

        // Hide 3 of the 4 non-featured slots initially to measure 1 vs 4 product render query counts cleanly.
        $nonFeatured = [];
        for ($i = 1; $i <= 4; $i++) {
            $item = Product::query()->withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'product_category_id' => $category->id,
                'name' => "Recent Non-Featured {$i}",
                'slug' => "recent-item-{$i}",
                'sku' => "RECENT-{$i}",
                'price_minor' => 1500 + ($i * 100),
                'stock_quantity' => 5,
                'is_published' => false,
                'is_featured' => false,
            ]);
            $item->forceFill(['created_at' => now()->subDays(4 - $i), 'updated_at' => now()->subDays(4 - $i)])->save();
            $nonFeatured[] = $item;
        }
        auth()->logout();
        \App\Facades\Settings::all();
        app(\App\Services\CompanyConfigService::class)->all();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('public.home'))->assertOk()->assertSee('Older Featured Bed');
        $queriesOneProduct = count(DB::getQueryLog());

        foreach ($nonFeatured as $item) {
            $item->forceFill(['is_published' => true])->save();
        }

        DB::flushQueryLog();
        $fourResponse = $this->get(route('public.home'))->assertOk();
        $queriesFourProducts = count(DB::getQueryLog());
        DB::disableQueryLog();

        // 1 featured + top 3 most recent non-featured occupy the 4 slots; oldest non-featured (#1) is excluded.
        $fourResponse->assertSee('Older Featured Bed')
            ->assertSee('Recent Non-Featured 4')
            ->assertSee('Recent Non-Featured 3')
            ->assertSee('Recent Non-Featured 2')
            ->assertDontSee('Recent Non-Featured 1');

        // Batched display pricing avoids N+1 quote() scaling across homepage products.
        $this->assertSame($queriesOneProduct, $queriesFourProducts);
    }

    public function test_admin_can_control_featured_ads_slider_before_product_showcase(): void
    {
        // Default slider appears before #pet-shop
        $defaultResponse = $this->get(route('public.home'));
        $defaultResponse->assertOk()
            ->assertSee('featured-ads-slider')
            ->assertSee('Dry nutrition for happy dogs')
            ->assertSee('Everyday meals cats come running for');

        $html = $defaultResponse->getContent();
        $this->assertLessThan(strpos($html, 'id="pet-shop"'), strpos($html, 'id="featured-ads-slider"'));

        // Admin updates slider via Homepage Customizer
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->put(route('admin.homepage.update'), [
            'hero_headline' => 'Your next best friend is waiting.',
            'hero_supporting' => 'Discover pets, shop food and accessories, and help animals find loving homes—all in one place.',
            'cta_primary_label' => 'Explore Pets',
            'cta_primary_url' => '#find-pets',
            'cta_secondary_label' => 'Shop Pet Supplies',
            'cta_secondary_url' => '#pet-shop',
            'cta_adoption_label' => 'Explore Adoption',
            'cta_adoption_url' => '#adoption-rescue',
            'announcement_text' => 'Welcome to PawHaven.',
            'announcement_enabled' => '1',
            'section_marketplace_visible' => '1',
            'section_shop_visible' => '1',
            'section_adoption_visible' => '1',
            'section_breeds_visible' => '1',
            'section_trust_safety_visible' => '1',
            'promo_slider_submitted' => '1',
            'promo_slider_enabled' => '1',
            'promo_slider_slides' => [
                [
                    'chip' => 'Custom Campaign',
                    'title' => 'Admin Controlled Slider Headline',
                    'description' => 'Managed directly from the Homepage Customizer.',
                    'cta_label' => 'Shop Now',
                    'cta_url' => '/shop',
                    'bg_color' => '#FFE7B0',
                    'art_type' => 'dog',
                    'image_url' => '',
                ],
            ],
        ])->assertRedirect(route('admin.homepage.index'));

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('Custom Campaign')
            ->assertSee('Admin Controlled Slider Headline');
    }
}
