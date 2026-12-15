<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\DiscountRedemption;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class PricingDisplayParityTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pricing = app(PricingService::class);
    }

    public function test_regular_base_and_sale_price_match_checkout_quote(): void
    {
        $regular = $this->product(['price_minor' => 2500, 'sale_price_minor' => null]);
        $onSale = $this->product(['price_minor' => 3000, 'sale_price_minor' => 2200]);

        $display = $this->pricing->resolveDisplayPricing(collect([$regular, $onSale]), SalesChannel::Online);

        $this->assertSame(2500, $display[$regular->id]['base_unit_minor']);
        $this->assertSame(2500, $display[$regular->id]['resolved_unit_minor']);
        $this->assertSame(2500, $display[$regular->id]['effective_unit_minor']);
        $this->assertSame(0, $display[$regular->id]['savings_minor']);
        $this->assertSame(0, $display[$regular->id]['discount_percent']);
        $this->assertFalse($display[$regular->id]['is_on_sale']);
        $this->assertFalse($display[$regular->id]['has_sale_price']);
        $this->assertSame(
            $this->pricing->quote([$regular->id => 1], SalesChannel::Online)['subtotal_minor'],
            $display[$regular->id]['effective_unit_minor'],
        );

        $this->assertSame(3000, $display[$onSale->id]['base_unit_minor']);
        $this->assertSame(2200, $display[$onSale->id]['resolved_unit_minor']);
        $this->assertSame(2200, $display[$onSale->id]['effective_unit_minor']);
        $this->assertSame(800, $display[$onSale->id]['savings_minor']);
        $this->assertSame(27, $display[$onSale->id]['discount_percent']);
        $this->assertTrue($display[$onSale->id]['is_on_sale']);
        $this->assertTrue($display[$onSale->id]['has_sale_price']);
        $this->assertSame(
            $this->pricing->quote([$onSale->id => 1], SalesChannel::Online)['subtotal_minor'],
            $display[$onSale->id]['effective_unit_minor'],
        );
    }

    public function test_pos_branch_override_takes_precedence_over_base_and_sale_price(): void
    {
        $owner = $this->owner();
        $branch = $this->branch();
        $discountedOverride = $this->product(['price_minor' => 10000, 'sale_price_minor' => 9000]);
        $higherOverride = $this->product(['price_minor' => 10000, 'sale_price_minor' => 7000]);

        $this->actingAs($owner);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $discountedOverride->id,
            'company_id' => $discountedOverride->company_id,
            'branch_id' => $branch->id,
            'price_minor' => 8000,
            'currency' => $discountedOverride->currency,
        ]);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $higherOverride->id,
            'company_id' => $higherOverride->company_id,
            'branch_id' => $branch->id,
            'price_minor' => 8500,
            'currency' => $higherOverride->currency,
        ]);
        auth()->logout();

        $display = $this->pricing->resolveDisplayPricing(
            collect([$discountedOverride, $higherOverride]),
            SalesChannel::PointOfSale,
            $branch->id,
        );

        foreach ([$discountedOverride, $higherOverride] as $product) {
            $quote = $this->pricing->quote([$product->id => 1], SalesChannel::PointOfSale, $branch->id);
            $this->assertSame($quote['subtotal_minor'], $display[$product->id]['effective_unit_minor']);
            $this->assertSame($quote['lines'][$product->id]['resolved_unit_minor'], $display[$product->id]['resolved_unit_minor']);
            $this->assertTrue($display[$product->id]['has_branch_override']);
            $this->assertFalse($display[$product->id]['has_sale_price']);
        }
    }

    public function test_online_branch_bound_and_company_wide_products_resolve_correctly(): void
    {
        $owner = $this->owner();
        $branch = $this->branch();
        $this->actingAs($owner);
        $companyWide = $this->product(['price_minor' => 5000, 'sale_price_minor' => null, 'branch_id' => null]);
        $branchBound = $this->product(['price_minor' => 5000, 'sale_price_minor' => 4500, 'branch_id' => $branch->id]);

        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $companyWide->id,
            'company_id' => $companyWide->company_id,
            'branch_id' => $branch->id,
            'price_minor' => 4000,
            'currency' => $companyWide->currency,
        ]);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $branchBound->id,
            'company_id' => $branchBound->company_id,
            'branch_id' => $branch->id,
            'price_minor' => 4100,
            'currency' => $branchBound->currency,
        ]);

        $branchPromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $branchBound->company_id,
            'branch_id' => $branch->id,
            'name' => 'Branch Online Special',
            'discount_type' => 'fixed',
            'discount_value' => 200,
            'minimum_purchase_minor' => 0,
            'priority' => 5,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $branchBound->currency,
        ]);
        $branchPromo->products()->attach([$companyWide->id, $branchBound->id]);
        auth()->logout();

        $display = $this->pricing->resolveDisplayPricing(collect([$companyWide, $branchBound]), SalesChannel::Online);

        // Company-wide online product does not inherit branch override or branch-only promo.
        $this->assertNull($display[$companyWide->id]['branch_id']);
        $this->assertSame(5000, $display[$companyWide->id]['effective_unit_minor']);
        $this->assertFalse($display[$companyWide->id]['has_branch_override']);
        $this->assertSame(
            $this->pricing->quote([$companyWide->id => 1], SalesChannel::Online, null)['subtotal_minor'],
            $display[$companyWide->id]['effective_unit_minor'],
        );

        // Branch-bound online product uses its own branch_id (matching OrderRequestController::quote).
        $this->assertSame($branch->id, $display[$branchBound->id]['branch_id']);
        $this->assertSame(3900, $display[$branchBound->id]['effective_unit_minor']);
        $this->assertTrue($display[$branchBound->id]['has_branch_override']);
        $this->assertSame(
            $this->pricing->quote([$branchBound->id => 1], SalesChannel::Online, $branch->id)['subtotal_minor'],
            $display[$branchBound->id]['effective_unit_minor'],
        );
    }

    public function test_channel_specific_and_both_channel_promotions_with_half_up_rounding_and_cap(): void
    {
        $branch = $this->branch();
        $productOnline = $this->product(['price_minor' => 2500]);
        $productPos = $this->product(['price_minor' => 2500]);
        $productBoth = $this->product(['price_minor' => 1999]);
        $productCapped = $this->product(['price_minor' => 2500]);

        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $productOnline->company_id,
            'name' => 'Online 10%',
            'discount_type' => 'percentage',
            'discount_value' => 1000,
            'minimum_purchase_minor' => 0,
            'priority' => 5,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $productOnline->currency,
        ])->products()->attach($productOnline->id);

        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $productPos->company_id,
            'name' => 'POS $2 off',
            'discount_type' => 'fixed',
            'discount_value' => 200,
            'minimum_purchase_minor' => 0,
            'priority' => 5,
            'sales_channel' => 'pos',
            'is_active' => true,
            'currency' => $productPos->currency,
        ])->products()->attach($productPos->id);

        // 1999 * 1500 bps = 299.85 -> half-up integer division gives 300 -> 1699
        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $productBoth->company_id,
            'name' => 'Both 15%',
            'discount_type' => 'percentage',
            'discount_value' => 1500,
            'minimum_purchase_minor' => 0,
            'priority' => 5,
            'sales_channel' => 'both',
            'is_active' => true,
            'currency' => $productBoth->currency,
        ])->products()->attach($productBoth->id);

        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $productCapped->company_id,
            'name' => 'Capped 80% max 400',
            'discount_type' => 'percentage',
            'discount_value' => 8000,
            'minimum_purchase_minor' => 0,
            'maximum_discount_minor' => 400,
            'priority' => 5,
            'sales_channel' => 'both',
            'is_active' => true,
            'currency' => $productCapped->currency,
        ])->products()->attach($productCapped->id);

        $all = collect([$productOnline, $productPos, $productBoth, $productCapped]);

        $onlineDisplay = $this->pricing->resolveDisplayPricing($all, SalesChannel::Online);
        $this->assertSame(2250, $onlineDisplay[$productOnline->id]['effective_unit_minor']);
        $this->assertSame(2500, $onlineDisplay[$productPos->id]['effective_unit_minor']);
        $this->assertSame(1699, $onlineDisplay[$productBoth->id]['effective_unit_minor']);
        $this->assertSame(2100, $onlineDisplay[$productCapped->id]['effective_unit_minor']);

        $posDisplay = $this->pricing->resolveDisplayPricing($all, SalesChannel::PointOfSale, $branch->id);
        $this->assertSame(2500, $posDisplay[$productOnline->id]['effective_unit_minor']);
        $this->assertSame(2300, $posDisplay[$productPos->id]['effective_unit_minor']);
        $this->assertSame(1699, $posDisplay[$productBoth->id]['effective_unit_minor']);
        $this->assertSame(2100, $posDisplay[$productCapped->id]['effective_unit_minor']);

        foreach ($all as $product) {
            $this->assertSame(
                $this->pricing->quote([$product->id => 1], SalesChannel::Online)['subtotal_minor'],
                $onlineDisplay[$product->id]['effective_unit_minor'],
            );
            $this->assertSame(
                $this->pricing->quote([$product->id => 1], SalesChannel::PointOfSale, $branch->id)['subtotal_minor'],
                $posDisplay[$product->id]['effective_unit_minor'],
            );
        }
    }

    public function test_product_category_storewide_priority_tie_schedule_and_usage_limit_match_quote(): void
    {
        $catA = $this->category('Cat A');
        $catB = $this->category('Cat B');
        $pProd = $this->product(['product_category_id' => $catB->id, 'price_minor' => 4000]);
        $pCat = $this->product(['product_category_id' => $catA->id, 'price_minor' => 4000]);
        $pStore = $this->product(['product_category_id' => $catB->id, 'price_minor' => 4000]);
        $customer = $this->customer();

        // Exhausted higher-priority promotion (usage_limit = 1 with 1 existing redemption).
        $exhausted = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pStore->company_id,
            'name' => 'Exhausted Offer',
            'discount_type' => 'fixed',
            'discount_value' => 1500,
            'minimum_purchase_minor' => 0,
            'usage_limit' => 1,
            'priority' => 99,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $pStore->currency,
        ]);
        $this->recordPromotionRedemption($exhausted, $customer);

        // Future and expired promotions should be ignored completely.
        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pStore->company_id,
            'name' => 'Future Offer',
            'discount_type' => 'fixed',
            'discount_value' => 900,
            'minimum_purchase_minor' => 0,
            'priority' => 90,
            'sales_channel' => 'online',
            'starts_at' => now()->addHour(),
            'is_active' => true,
            'currency' => $pStore->currency,
        ]);
        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pStore->company_id,
            'name' => 'Expired Offer',
            'discount_type' => 'fixed',
            'discount_value' => 900,
            'minimum_purchase_minor' => 0,
            'priority' => 89,
            'sales_channel' => 'online',
            'ends_at' => now()->subMinute(),
            'is_active' => true,
            'currency' => $pStore->currency,
        ]);

        // Priority tie on $pProd: lower ID (winner) must beat higher ID.
        $tieWinner = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pProd->company_id,
            'name' => 'Tie Winner',
            'discount_type' => 'fixed',
            'discount_value' => 700,
            'minimum_purchase_minor' => 0,
            'priority' => 50,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $pProd->currency,
        ]);
        $tieWinner->products()->attach($pProd->id);

        $tieLoser = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pProd->company_id,
            'name' => 'Tie Loser',
            'discount_type' => 'fixed',
            'discount_value' => 1200,
            'minimum_purchase_minor' => 0,
            'priority' => 50,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $pProd->currency,
        ]);
        $tieLoser->products()->attach($pProd->id);

        $catPromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pCat->company_id,
            'name' => 'Category Offer',
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'minimum_purchase_minor' => 0,
            'priority' => 30,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $pCat->currency,
        ]);
        $catPromo->categories()->attach($catA->id);

        $storewide = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $pStore->company_id,
            'name' => 'Storewide Fallback',
            'discount_type' => 'fixed',
            'discount_value' => 250,
            'minimum_purchase_minor' => 0,
            'priority' => 10,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $pStore->currency,
        ]);

        $display = $this->pricing->resolveDisplayPricing(collect([$pProd, $pCat, $pStore]), SalesChannel::Online);

        $this->assertSame($tieWinner->id, $display[$pProd->id]['promotion_id']);
        $this->assertSame(3300, $display[$pProd->id]['effective_unit_minor']);

        $this->assertSame($catPromo->id, $display[$pCat->id]['promotion_id']);
        $this->assertSame(3500, $display[$pCat->id]['effective_unit_minor']);

        $this->assertSame($storewide->id, $display[$pStore->id]['promotion_id']);
        $this->assertSame(3750, $display[$pStore->id]['effective_unit_minor']);

        foreach ([$pProd, $pCat, $pStore] as $product) {
            $quote = $this->pricing->quote([$product->id => 1], SalesChannel::Online);
            $this->assertSame($quote['promotion_id'], $display[$product->id]['promotion_id']);
            $this->assertSame($quote['subtotal_minor'], $display[$product->id]['effective_unit_minor']);
        }
    }

    public function test_minimum_purchase_threshold_and_coupon_exclusion_document_cart_context_limits(): void
    {
        $product = $this->product(['price_minor' => 2000]);
        $customer = $this->customer();

        $thresholdPromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $product->company_id,
            'name' => 'Spend 50 Get 20% Off',
            'discount_type' => 'percentage',
            'discount_value' => 2000,
            'minimum_purchase_minor' => 5000,
            'priority' => 20,
            'sales_channel' => 'online',
            'stack_with_coupon' => true,
            'is_active' => true,
            'currency' => $product->currency,
        ]);
        $thresholdPromo->products()->attach($product->id);

        $unitPromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $product->company_id,
            'name' => 'Instant 10% Off',
            'discount_type' => 'percentage',
            'discount_value' => 1000,
            'minimum_purchase_minor' => 0,
            'priority' => 10,
            'sales_channel' => 'online',
            'stack_with_coupon' => true,
            'is_active' => true,
            'currency' => $product->currency,
        ]);
        $unitPromo->products()->attach($product->id);

        // Coupon exists (even with per_customer_limit=1), but generic display pricing must never apply coupons.
        Coupon::query()->withoutGlobalScopes()->create([
            'company_id' => $product->company_id,
            'code' => 'VIP500',
            'name' => 'VIP Coupon',
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'minimum_purchase_minor' => 0,
            'per_customer_limit' => 1,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $product->currency,
        ])->products()->attach($product->id);

        $display = $this->pricing->resolveDisplayPricing(collect([$product]), SalesChannel::Online);

        // Qty 1 parity: threshold promo ($50 min > $20 unit) is skipped, instant 10% applies, coupon excluded.
        $this->assertSame($unitPromo->id, $display[$product->id]['promotion_id']);
        $this->assertSame(1800, $display[$product->id]['effective_unit_minor']);
        $this->assertSame(
            $this->pricing->quote([$product->id => 1], SalesChannel::Online)['subtotal_minor'],
            $display[$product->id]['effective_unit_minor'],
        );

        // Threshold promotion is cleanly exposed as informational metadata only.
        $this->assertNotNull($display[$product->id]['conditional_promotion']);
        $this->assertSame($thresholdPromo->id, $display[$product->id]['conditional_promotion']['id']);
        $this->assertSame(5000, $display[$product->id]['conditional_promotion']['minimum_purchase_minor']);

        // Context-dependent quote behavior (qty=3 unlocks threshold promo; coupon requires customer/code context).
        $qtyThreeQuote = $this->pricing->quote([$product->id => 3], SalesChannel::Online);
        $this->assertSame($thresholdPromo->id, $qtyThreeQuote['promotion_id']);
        $this->assertSame(4800, $qtyThreeQuote['subtotal_minor']);

        $couponQuote = $this->pricing->quote([$product->id => 1], SalesChannel::Online, null, 'VIP500', $customer, $customer->email);
        $this->assertSame(500, $couponQuote['coupon_discount_minor']);
        $this->assertSame(1300, $couponQuote['subtotal_minor']);
    }

    public function test_currency_mismatch_empty_collection_company_and_branch_errors(): void
    {
        // 19. Empty collection performs zero database queries.
        DB::enableQueryLog();
        DB::flushQueryLog();
        $emptyResult = $this->pricing->resolveDisplayPricing(collect(), SalesChannel::Online);
        $this->assertSame([], $emptyResult);
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        // 18. Branch price currency mismatch mirrors quote() ValidationException.
        $owner = $this->owner();
        $branch = $this->branch();
        $otherBranch = $this->branch();
        $this->actingAs($owner);
        $product = $this->product(['branch_id' => $branch->id, 'price_minor' => 2500]);
        BranchProductPrice::query()->withoutGlobalScopes()->create([
            'product_id' => $product->id,
            'company_id' => $product->company_id,
            'branch_id' => $branch->id,
            'price_minor' => 2000,
            'currency' => 'EUR',
        ]);
        auth()->logout();

        try {
            $this->pricing->resolveDisplayPricing(collect([$product]), SalesChannel::Online);
            $this->fail('Mismatched branch price currency must raise ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        // 21. Branch-incompatible product against explicit POS branch or inactive branch.
        BranchProductPrice::query()->withoutGlobalScopes()->where('product_id', $product->id)->delete();
        try {
            $this->pricing->resolveDisplayPricing(collect([$product]), SalesChannel::PointOfSale, $otherBranch->id);
            $this->fail('Branch-incompatible product must raise ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        $branch->forceFill(['is_active' => false])->save();
        try {
            $this->pricing->resolveDisplayPricing(collect([$product]), SalesChannel::Online);
            $this->fail('Online product assigned to an inactive branch must raise ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        // 20. Inactive installation company fails closed cleanly.
        $companyProduct = $this->product(['branch_id' => null]);
        $company = Company::query()->withoutGlobalScopes()->findOrFail($companyProduct->company_id);
        $company->forceFill(['is_active' => false])->save();

        try {
            $this->pricing->resolveDisplayPricing(collect([$companyProduct]), SalesChannel::Online);
            $this->fail('Inactive company must fail closed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }
    }

    public function test_missing_installation_company_fails_closed(): void
    {
        $company = Company::query()->withoutGlobalScopes()->firstOrFail();
        $company->delete();

        $detached = new Product([
            'company_id' => $company->id,
            'is_published' => true,
            'price_minor' => 1000,
            'currency' => 'USD',
        ]);
        $detached->id = 99999;

        try {
            $this->pricing->resolveDisplayPricing(collect([$detached]), SalesChannel::Online);
            $this->fail('Missing installation company must fail closed.');
        } catch (ValidationException|AuthorizationException $exception) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_resolve_display_pricing_query_count_does_not_grow_with_product_count(): void
    {
        $owner = $this->owner();
        $posBranch = $this->branch();
        $onlineBranch = $this->branch();
        $categories = collect(range(1, 5))->map(fn (int $i): ProductCategory => $this->category("Catalog Cat {$i}"));
        $customer = $this->customer();

        $this->actingAs($owner);
        $products = collect();
        for ($i = 1; $i <= 24; $i++) {
            $category = $categories[($i - 1) % 5];
            $branchId = match ($i % 6) {
                0 => $posBranch->id,
                2, 5 => $onlineBranch->id,
                default => null,
            };
            $base = 2000 + ($i * 150);
            $product = $this->product([
                'product_category_id' => $category->id,
                'branch_id' => $branchId,
                'price_minor' => $base,
                'sale_price_minor' => $i % 3 === 0 ? $base - 250 : null,
                'is_featured' => $i <= 6,
            ]);
            $products->push($product);

            if ($i <= 6) {
                BranchProductPrice::query()->withoutGlobalScopes()->create([
                    'product_id' => $product->id,
                    'company_id' => $product->company_id,
                    'branch_id' => $branchId === $onlineBranch->id ? $onlineBranch->id : $posBranch->id,
                    'price_minor' => $base - 400,
                    'currency' => $product->currency,
                ]);
            }
        }

        $companyId = $products->first()->company_id;
        $currency = $products->first()->currency;

        $storewide = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'name' => 'Storewide 5%',
            'discount_type' => 'percentage',
            'discount_value' => 500,
            'minimum_purchase_minor' => 0,
            'priority' => 5,
            'sales_channel' => 'both',
            'is_active' => true,
            'currency' => $currency,
        ]);

        $catPromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'name' => 'Cat 1 & 2 Promo',
            'discount_type' => 'fixed',
            'discount_value' => 300,
            'minimum_purchase_minor' => 0,
            'priority' => 15,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $currency,
        ]);
        $catPromo->categories()->attach([$categories[0]->id, $categories[1]->id]);

        $cappedPromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'name' => 'Capped 20% Promo',
            'discount_type' => 'percentage',
            'discount_value' => 2000,
            'minimum_purchase_minor' => 0,
            'usage_limit' => 5,
            'priority' => 25,
            'sales_channel' => 'both',
            'is_active' => true,
            'currency' => $currency,
        ]);
        $cappedPromo->products()->attach([$products[0]->id, $products[1]->id, $products[2]->id]);
        $this->recordPromotionRedemption($cappedPromo, $customer);

        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'name' => 'High Threshold Cart Promo',
            'discount_type' => 'percentage',
            'discount_value' => 3000,
            'minimum_purchase_minor' => 20000,
            'priority' => 50,
            'sales_channel' => 'online',
            'is_active' => true,
            'currency' => $currency,
        ])->products()->attach($products->pluck('id')->all());

        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'branch_id' => $posBranch->id,
            'name' => 'POS Branch Bonus',
            'discount_type' => 'fixed',
            'discount_value' => 150,
            'minimum_purchase_minor' => 0,
            'priority' => 30,
            'sales_channel' => 'pos',
            'is_active' => true,
            'currency' => $currency,
        ]);
        auth()->logout();

        // Online catalog scaling: 4 products vs all 24 products.
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->pricing->resolveDisplayPricing($products->take(4)->values(), SalesChannel::Online);
        $onlineQueriesFour = count(DB::getQueryLog());

        DB::flushQueryLog();
        $onlineAll = $this->pricing->resolveDisplayPricing($products, SalesChannel::Online);
        $onlineQueriesTwentyFour = count(DB::getQueryLog());

        // POS eligible products for $posBranch: 4 products vs all 20 eligible POS products.
        $posProducts = $products->filter(fn (Product $p): bool => $p->branch_id === null || $p->branch_id === $posBranch->id)->values();
        DB::flushQueryLog();
        $this->pricing->resolveDisplayPricing($posProducts->take(4)->values(), SalesChannel::PointOfSale, $posBranch->id);
        $posQueriesFour = count(DB::getQueryLog());

        DB::flushQueryLog();
        $posAll = $this->pricing->resolveDisplayPricing($posProducts, SalesChannel::PointOfSale, $posBranch->id);
        $posQueriesTwenty = count(DB::getQueryLog());
        DB::disableQueryLog();

        fwrite(STDOUT, 'DISPLAY_PRICING_PERF '.json_encode([
            'online_4' => $onlineQueriesFour,
            'online_24' => $onlineQueriesTwentyFour,
            'pos_4' => $posQueriesFour,
            'pos_20' => $posQueriesTwenty,
        ], JSON_THROW_ON_ERROR).PHP_EOL);

        $this->assertLessThanOrEqual(10, $onlineQueriesTwentyFour);
        $this->assertSame($onlineQueriesFour, $onlineQueriesTwentyFour);

        $this->assertLessThanOrEqual(10, $posQueriesTwenty);
        $this->assertSame($posQueriesFour, $posQueriesTwenty);

        // Verify parity across every single seeded product for Online & POS.
        foreach ($products as $product) {
            $onlineQuote = $this->pricing->quote([$product->id => 1], SalesChannel::Online, $product->branch_id);
            $this->assertSame($onlineQuote['subtotal_minor'], $onlineAll[$product->id]['effective_unit_minor']);
            $this->assertSame($onlineQuote['promotion_id'], $onlineAll[$product->id]['promotion_id']);
        }
        foreach ($posProducts as $product) {
            $posQuote = $this->pricing->quote([$product->id => 1], SalesChannel::PointOfSale, $posBranch->id);
            $this->assertSame($posQuote['subtotal_minor'], $posAll[$product->id]['effective_unit_minor']);
            $this->assertSame($posQuote['promotion_id'], $posAll[$product->id]['promotion_id']);
        }
    }

    public function test_unpublished_and_archived_products_fail_closed(): void
    {
        $unpublished = $this->product(['is_published' => false]);
        $archived = $this->product(['is_published' => true]);
        $archived->forceFill(['archived_at' => now()->subMinute()])->save();

        foreach ([$unpublished, $archived] as $invalid) {
            try {
                $this->pricing->resolveDisplayPricing(collect([$invalid]), SalesChannel::Online);
                $this->fail('Unpublished or archived products must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('cart', $exception->errors());
            }

            try {
                $this->pricing->quote([$invalid->id => 1], SalesChannel::Online);
                $this->fail('quote() must also reject unpublished or archived products.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('cart', $exception->errors());
            }
        }
    }

    public function test_inactive_category_and_category_company_mismatch_fail_closed(): void
    {
        $inactiveCategory = $this->category('Inactive Cat');
        $inactiveCategory->forceFill(['is_active' => false])->save();
        $productInactiveCat = $this->product(['product_category_id' => $inactiveCategory->id]);

        try {
            $this->pricing->resolveDisplayPricing(collect([$productInactiveCat]), SalesChannel::Online);
            $this->fail('Inactive category products must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        try {
            $this->pricing->quote([$productInactiveCat->id => 1], SalesChannel::Online);
            $this->fail('quote() must also reject inactive category products.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        $baseProduct = $this->product();
        $foreignCategoryProduct = $baseProduct->replicate();
        $foreignCategoryProduct->id = $baseProduct->id;
        $foreignCategoryProduct->product_category_id = $baseProduct->product_category_id + 999;

        try {
            $this->pricing->resolveDisplayPricing(collect([$foreignCategoryProduct]), SalesChannel::Online);
            $this->fail('Category outside the product company must fail closed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }
    }

    public function test_mixed_currency_and_multiple_company_collections_fail_closed(): void
    {
        $usdProduct = $this->product(['price_minor' => 2000]);
        $eurProduct = $this->product(['price_minor' => 2500]);
        $baseOtherCompany = $this->product(['price_minor' => 3000]);

        DB::table('products')->where('id', $eurProduct->id)->update(['currency' => 'EUR']);
        $eurProduct->refresh();

        try {
            $this->pricing->resolveDisplayPricing(collect([$usdProduct, $eurProduct]), SalesChannel::Online);
            $this->fail('Mixed-currency collections must fail closed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        try {
            $this->pricing->quote([$usdProduct->id => 1, $eurProduct->id => 1], SalesChannel::Online);
            $this->fail('quote() must also reject mixed-currency collections.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        $secondCompanyProduct = $baseOtherCompany->replicate();
        $secondCompanyProduct->id = $baseOtherCompany->id;
        $secondCompanyProduct->company_id = $usdProduct->company_id + 99;

        try {
            $this->pricing->resolveDisplayPricing(collect([$usdProduct, $secondCompanyProduct]), SalesChannel::Online);
            $this->fail('Multi-company product collections must fail closed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }
    }

    public function test_inactive_promotion_and_exact_schedule_boundaries_match_quote(): void
    {
        $frozenNow = now()->startOfSecond();
        $this->travelTo($frozenNow);

        $product = $this->product(['price_minor' => 4000]);

        // Inactive promotion must be excluded.
        $inactive = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $product->company_id,
            'name' => 'Inactive Offer',
            'discount_type' => 'fixed',
            'discount_value' => 1000,
            'minimum_purchase_minor' => 0,
            'priority' => 100,
            'sales_channel' => 'online',
            'is_active' => false,
            'currency' => $product->currency,
        ]);
        $inactive->products()->attach($product->id);

        // Promotion ending at exact $frozenNow must be excluded (`ends_at > now`).
        $endingNow = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $product->company_id,
            'name' => 'Ends At Boundary',
            'discount_type' => 'fixed',
            'discount_value' => 900,
            'minimum_purchase_minor' => 0,
            'priority' => 90,
            'sales_channel' => 'online',
            'starts_at' => $frozenNow->copy()->subHour(),
            'ends_at' => $frozenNow,
            'is_active' => true,
            'currency' => $product->currency,
        ]);
        $endingNow->products()->attach($product->id);

        // Promotion starting at exact $frozenNow and ending 1s later must be included (`starts_at <= now` and `ends_at > now`).
        $startingNow = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $product->company_id,
            'name' => 'Starts At Boundary',
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'minimum_purchase_minor' => 0,
            'priority' => 50,
            'sales_channel' => 'online',
            'starts_at' => $frozenNow,
            'ends_at' => $frozenNow->copy()->addSecond(),
            'is_active' => true,
            'currency' => $product->currency,
        ]);
        $startingNow->products()->attach($product->id);

        $display = $this->pricing->resolveDisplayPricing(collect([$product]), SalesChannel::Online);
        $quote = $this->pricing->quote([$product->id => 1], SalesChannel::Online);

        $this->assertSame($startingNow->id, $display[$product->id]['promotion_id']);
        $this->assertSame(3500, $display[$product->id]['effective_unit_minor']);
        $this->assertSame($quote['promotion_id'], $display[$product->id]['promotion_id']);
        $this->assertSame($quote['subtotal_minor'], $display[$product->id]['effective_unit_minor']);

        // Advance 1 second so $startingNow reaches exact ends_at boundary and is excluded.
        $this->travel(1)->second();
        $afterEndDisplay = $this->pricing->resolveDisplayPricing(collect([$product]), SalesChannel::Online);
        $afterEndQuote = $this->pricing->quote([$product->id => 1], SalesChannel::Online);

        $this->assertNull($afterEndDisplay[$product->id]['promotion_id']);
        $this->assertSame(4000, $afterEndDisplay[$product->id]['effective_unit_minor']);
        $this->assertSame($afterEndQuote['promotion_id'], $afterEndDisplay[$product->id]['promotion_id']);
        $this->assertSame($afterEndQuote['subtotal_minor'], $afterEndDisplay[$product->id]['effective_unit_minor']);
    }

    private function branch(): Branch
    {
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        return Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Display Pricing Branch',
            'code' => 'DISP-'.strtoupper(Str::random(5)),
            'is_active' => true,
        ]);
    }

    private function category(string $name): ProductCategory
    {
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        return ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $name,
            'slug' => Str::slug($name.'-'.Str::random(5)),
            'is_active' => true,
        ]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
    }

    private function owner(): User
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner);

        return $owner;
    }

    /** @param array<string, mixed> $overrides */
    private function product(array $overrides = []): Product
    {
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $categoryId = $overrides['product_category_id'] ?? $this->category('General')->id;
        $key = strtoupper(Str::random(8));

        return Product::query()->withoutGlobalScopes()->create(array_merge([
            'company_id' => $company->id,
            'product_category_id' => $categoryId,
            'name' => 'Parity Product '.$key,
            'slug' => 'parity-product-'.strtolower($key),
            'sku' => 'PARITY-'.$key,
            'price_minor' => 2500,
            'stock_quantity' => 10,
            'is_published' => true,
        ], $overrides));
    }

    private function recordPromotionRedemption(Promotion $promotion, User $customer): void
    {
        $order = Order::query()->withoutGlobalScopes()->create([
            'company_id' => $promotion->company_id,
            'order_number' => 'PH-TEST-'.strtoupper(Str::random(8)),
            'user_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'shipping_address' => '1 Test Way',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 1000,
            'delivery_fee_minor' => 0,
            'total_minor' => 1000,
            'currency' => $promotion->currency,
        ]);

        DiscountRedemption::query()->create([
            'order_id' => $order->id,
            'promotion_id' => $promotion->id,
            'customer_user_id' => $customer->id,
            'customer_key' => hash('sha256', mb_strtolower($customer->email)),
            'promotion_discount_minor' => 100,
            'coupon_discount_minor' => 0,
            'currency' => $promotion->currency,
        ]);
    }
}
