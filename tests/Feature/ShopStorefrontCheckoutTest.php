<?php

namespace Tests\Feature;

use App\Enums\DeliveryMethod;
use App\Enums\FulfilmentAction;
use App\Enums\FulfilmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\DiscountRedemption;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopStorefrontCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function createPublishedProduct(string $name, string $sku, int $priceMinor, int $stock = 20, ?ProductCategory $category = null): Product
    {
        $company = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['slug' => 'pawhaven'],
            ['name' => 'PawHaven', 'is_active' => true, 'currency' => 'USD']
        );

        if (! $category) {
            $category = ProductCategory::query()->withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'name' => 'Cat Accessories '.Str::random(4),
                'slug' => 'cat-acc-'.strtolower(Str::random(5)),
                'is_active' => true,
            ]);
        }

        return Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id' => null,
            'product_category_id' => $category->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.strtolower(Str::random(4)),
            'sku' => $sku,
            'short_description' => 'Short desc for '.$name,
            'description' => 'Full description for '.$name,
            'price_minor' => $priceMinor,
            'stock_quantity' => $stock,
            'is_published' => true,
            'is_featured' => true,
        ]);
    }

    public function test_public_storefront_browse_filter_and_product_detail_work(): void
    {
        $company = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['slug' => 'pawhaven'],
            ['name' => 'PawHaven', 'is_active' => true, 'currency' => 'USD']
        );
        $catFood = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Cat Food',
            'slug' => 'cat-food',
            'is_active' => true,
        ]);
        $dogFood = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Dog Food',
            'slug' => 'dog-food',
            'is_active' => true,
        ]);

        $catItem = $this->createPublishedProduct('Premium Cat Food', 'CAT-FOOD-1', 2499, 20, $catFood);
        $dogItem = $this->createPublishedProduct('Chicken Dog Feast', 'DOG-FOOD-1', 1999, 20, $dogFood);

        $this->get(route('shop.index'))
            ->assertOk()
            ->assertSee('Premium Cat Food')
            ->assertSee('USD 24.99')
            ->assertSee('Chicken Dog Feast')
            ->assertSee('USD 19.99');

        $this->get(route('shop.index', ['category' => $catFood->id]))
            ->assertOk()
            ->assertSee('Premium Cat Food')
            ->assertDontSee('Chicken Dog Feast');

        $this->get(route('shop.show', $catItem->slug))
            ->assertOk()
            ->assertSee('Premium Cat Food')
            ->assertSee('CAT-FOOD-1')
            ->assertSee('20 in stock')
            ->assertSee('Add to Cart');
    }

    public function test_cart_add_update_remove_and_stock_cap_validation(): void
    {
        $product = $this->createPublishedProduct('Aquarium Fish Food', 'FISH-100', 699, 3);

        // Add 2 units
        $this->post(route('shop.cart.add'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertRedirect();

        $this->get(route('shop.cart'))
            ->assertOk()
            ->assertSee('Aquarium Fish Food')
            ->assertSee('USD 13.98');

        // Attempt to update beyond available stock (3) -> rejected
        $this->patch(route('shop.cart.update', $product), ['quantity' => 5])
            ->assertRedirect(route('shop.cart'))
            ->assertSessionHas('error');

        // Update to valid quantity 3
        $this->patch(route('shop.cart.update', $product), ['quantity' => 3])
            ->assertRedirect(route('shop.cart'))
            ->assertSessionHas('success');

        $this->get(route('shop.cart'))
            ->assertOk()
            ->assertSee('USD 20.97');

        // Remove item
        $this->delete(route('shop.cart.remove', $product))
            ->assertRedirect(route('shop.cart'))
            ->assertSessionHas('success');

        $this->get(route('shop.cart'))
            ->assertOk()
            ->assertSee('Your cart is empty');
    }

    public function test_authenticated_customer_can_place_multi_item_cod_order_and_deduct_stock(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $otherCustomer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        $p1 = $this->createPublishedProduct('Colorful Cat Collar', 'CAT-COLLAR-001', 1299, 20);
        $p2 = $this->createPublishedProduct('Premium Fish Food', 'FISH-FOOD-100', 699, 20);

        $this->actingAs($customer)->post(route('shop.cart.add'), ['product_id' => $p1->id, 'quantity' => 2]);
        $this->actingAs($customer)->post(route('shop.cart.add'), ['product_id' => $p2->id, 'quantity' => 1]);

        $quoteResponse = $this->actingAs($customer)->postJson(route('shop.cart.quote'), []);
        $quoteResponse->assertOk();
        $quoteData = $quoteResponse->json();

        $this->assertSame(2 * 1299 + 699, $quoteData['subtotal_minor']);

        $submissionKey = (string) Str::uuid();
        $checkoutResponse = $this->actingAs($customer)->post(route('shop.cart.checkout'), [
            'submission_key' => $submissionKey,
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'notes' => 'Leave at porch',
            'pricing_signature' => $quoteData['signature'],
            'pricing_issued_at' => $quoteData['issued_at'],
            'accepted_pricing_signature' => $quoteData['signature'],
        ]);

        $checkoutResponse->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $order = Order::query()->withoutGlobalScopes()->with('items')->where('online_submission_key', $submissionKey)->first();
        $this->assertNotNull($order);
        $this->assertSame((int) $customer->id, (int) $order->user_id);
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertCount(2, $order->items);

        $this->assertSame(18, $p1->fresh()->stock_quantity);
        $this->assertSame(19, $p2->fresh()->stock_quantity);
        $this->assertSame(2, InventoryMovement::query()->withoutGlobalScopes()->where('order_id', $order->id)->count());

        // Cart is cleared after checkout
        $this->assertSame([], session('shop_cart', []));

        // Customer sees their order on /dashboard; another customer cannot cancel/view it
        $this->actingAs($customer)->get(route('dashboard'))->assertOk()->assertSee($order->order_number);
        $this->actingAs($otherCustomer)->post(route('orders.cancel', $order))->assertForbidden();
    }

    public function test_admin_does_not_see_cart_or_purchasing_controls_on_storefront(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $product = $this->createPublishedProduct('Admin Check Collar', 'ADM-COL-1', 1299, 20);

        // Admin sees product info on /home, /shop, /shop/{slug} without Cart or Buy/Add to Cart
        $this->actingAs($admin)->get(route('public.home'))
            ->assertOk()
            ->assertSee('Admin Check Collar')
            ->assertSee('USD 12.99')
            ->assertDontSee('Shopping Cart')
            ->assertDontSee('Add to Cart')
            ->assertDontSee('Submit Buy Request');

        $this->actingAs($admin)->get(route('shop.index'))
            ->assertOk()
            ->assertSee('Admin Check Collar')
            ->assertDontSee('Add to Cart')
            ->assertDontSee('aria-label="Shopping Cart"', false);

        $this->actingAs($admin)->get(route('shop.show', $product->slug))
            ->assertOk()
            ->assertSee('Admin Check Collar')
            ->assertSee('Admin Storefront View')
            ->assertDontSee('Add to Cart');

        $this->actingAs($admin)->get(route('shop.cart'))->assertRedirect(route('shop.index'));
        $this->actingAs($admin)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 1])->assertForbidden();

        // Customer retains Cart and Add to Cart
        $this->actingAs($customer)->get(route('public.home'))
            ->assertOk()
            ->assertSee('Shopping Cart')
            ->assertSee('Add to Cart')
            ->assertSee('Buy Now');
    }

    public function test_storefront_enforces_unpublished_inactive_branch_and_cross_company_isolation(): void
    {
        $company = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['slug' => 'pawhaven'],
            ['name' => 'PawHaven', 'is_active' => true, 'currency' => 'USD']
        );
        $category = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Isolation Cat',
            'slug' => 'isolation-cat',
            'is_active' => true,
        ]);

        $draftProduct = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $category->id,
            'name' => 'Hidden Draft Product',
            'slug' => 'hidden-draft-product',
            'sku' => 'DRAFT-01',
            'price_minor' => 999,
            'stock_quantity' => 5,
            'is_published' => false,
        ]);

        $inactiveBranch = Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Closed Branch',
            'code' => 'CLOSED-1',
            'is_active' => true,
        ]);
        $inactiveBranchProduct = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $category->id,
            'name' => 'Closed Branch Item',
            'slug' => 'closed-branch-item',
            'sku' => 'BRANCH-OFF-1',
            'price_minor' => 1500,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);
        $inactiveBranchProduct->forceFill(['branch_id' => $inactiveBranch->id])->save();
        $inactiveBranch->forceFill(['is_active' => false])->save();

        $liveProduct = $this->createPublishedProduct('Visible Store Product', 'VIS-01', 1499, 10, $category);

        // Draft and inactive-branch products are blocked from /shop, /shop/{slug}, and cart
        $this->get(route('shop.index'))
            ->assertOk()
            ->assertSee('Visible Store Product')
            ->assertDontSee('Hidden Draft Product')
            ->assertDontSee('Closed Branch Item');

        $this->get(route('shop.show', $draftProduct->slug))->assertNotFound();
        $this->get(route('shop.show', $inactiveBranchProduct->slug))->assertNotFound();
        $this->post(route('shop.cart.add'), ['product_id' => $draftProduct->id, 'quantity' => 1])->assertNotFound();
        $this->post(route('shop.cart.add'), ['product_id' => $inactiveBranchProduct->id, 'quantity' => 1])->assertNotFound();

        // Product::published() still enforces HasBusinessScope for Admin without membership
        $unassignedAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($unassignedAdmin);
        $this->assertSame(0, Product::query()->published()->count());
        auth()->logout();

        // Deactivating the installation company fails closed on public storefront
        $company->forceFill(['is_active' => false])->save();

        $this->get(route('shop.index'))
            ->assertOk()
            ->assertDontSee('Visible Store Product');
        $this->get(route('shop.show', $liveProduct->slug))->assertNotFound();
    }

    public function test_checkout_prevents_tampered_pricing_insufficient_stock_duplicate_submission_and_concurrent_oversell(): void
    {
        $customerA = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $customerB = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $product = $this->createPublishedProduct('Limited Stock Toy', 'LIM-TOY-1', 1500, 2);

        // 1. Tampered pricing signature is rejected without creating order or deducting stock
        $this->actingAs($customerA)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 2]);
        $quoteA = $this->actingAs($customerA)->postJson(route('shop.cart.quote'), [])->assertOk()->json();

        $this->actingAs($customerA)->post(route('shop.cart.checkout'), [
            'submission_key' => (string) Str::uuid(),
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'pricing_signature' => str_repeat('a', 64),
            'pricing_issued_at' => $quoteA['issued_at'],
            'accepted_pricing_signature' => str_repeat('a', 64),
        ])->assertSessionHasErrors('pricing_signature');

        $this->assertSame(0, Order::query()->withoutGlobalScopes()->count());
        $this->assertSame(2, $product->fresh()->stock_quantity);

        // 2. Customer B quotes 1 unit while stock=2, then Customer A buys all 2 units first
        $this->actingAs($customerB)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $quoteB = $this->actingAs($customerB)->postJson(route('shop.cart.quote'), [])->assertOk()->json();

        $submissionKeyA = (string) Str::uuid();
        $payloadA = [
            'submission_key' => $submissionKeyA,
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'notes' => 'Order A',
            'pricing_signature' => $quoteA['signature'],
            'pricing_issued_at' => $quoteA['issued_at'],
            'accepted_pricing_signature' => $quoteA['signature'],
        ];

        $this->actingAs($customerA)->post(route('shop.cart.checkout'), $payloadA)
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $this->assertSame(1, Order::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, $product->fresh()->stock_quantity);

        // 3. Duplicate submission with same submission_key + same payload does NOT deduct stock twice or create duplicate order
        $this->actingAs($customerA)->withSession(['shop_cart' => [$product->id => 2]])
            ->post(route('shop.cart.checkout'), $payloadA)
            ->assertRedirect(route('dashboard'));
        $this->assertSame(1, Order::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, $product->fresh()->stock_quantity);

        // 4. Same submission_key with different payload is rejected
        $mismatchedPayload = $payloadA;
        $mismatchedPayload['shipping_city'] = 'Dallas';
        $this->actingAs($customerA)->withSession(['shop_cart' => [$product->id => 2]])
            ->post(route('shop.cart.checkout'), $mismatchedPayload)
            ->assertSessionHasErrors('submission_key');

        // 5. Concurrent Customer B checkout for 1 unit fails cleanly because stock is now 0 (no oversell)
        $this->actingAs($customerB)->withSession(['shop_cart' => [$product->id => 1]])
            ->post(route('shop.cart.checkout'), [
                'submission_key' => (string) Str::uuid(),
                'customer_phone' => '+15550109999',
                'shipping_address' => '456 Bark Ave',
                'shipping_city' => 'Austin',
                'pricing_signature' => $quoteB['signature'],
                'pricing_issued_at' => $quoteB['issued_at'],
                'accepted_pricing_signature' => $quoteB['signature'],
            ])->assertSessionHasErrors('cart');

        $this->assertSame(1, Order::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, $product->fresh()->stock_quantity);
    }

    public function test_cancellation_restores_stock_once_and_admin_can_manage_fulfilment(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $company = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['slug' => 'pawhaven'],
            ['name' => 'PawHaven', 'is_active' => true]
        );
        BusinessMembership::query()->create([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'role' => BusinessAccessService::OWNER,
            'branch_id' => null,
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $product = $this->createPublishedProduct('Cancelable Collar', 'CAN-COL-1', 1299, 10);

        // Customer places COD order for 3 units
        $this->actingAs($customer)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 3]);
        $quote = $this->actingAs($customer)->postJson(route('shop.cart.quote'), [])->assertOk()->json();
        $submissionKey = (string) Str::uuid();

        $this->actingAs($customer)->post(route('shop.cart.checkout'), [
            'submission_key' => $submissionKey,
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'pricing_signature' => $quote['signature'],
            'pricing_issued_at' => $quote['issued_at'],
            'accepted_pricing_signature' => $quote['signature'],
        ])->assertRedirect(route('dashboard'));

        $order = Order::query()->withoutGlobalScopes()->where('online_submission_key', $submissionKey)->firstOrFail();
        $this->assertSame(7, $product->fresh()->stock_quantity);

        // Customer cancels while AwaitingConfirmation -> stock restored once to 10
        $this->actingAs($customer)->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(FulfilmentStatus::Cancelled, $order->fresh()->fulfilment_status);
        $this->assertSame(10, $product->fresh()->stock_quantity);

        // Second cancel attempt is forbidden and does not restore stock again
        $this->actingAs($customer)->post(route('orders.cancel', $order))
            ->assertForbidden();
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertSame(2, InventoryMovement::query()->withoutGlobalScopes()->where('order_id', $order->id)->count());

        // Customer places a second order -> Admin views it in Fulfilment & Order Management and confirms it
        $this->actingAs($customer)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 2]);
        $quote2 = $this->actingAs($customer)->postJson(route('shop.cart.quote'), [])->assertOk()->json();
        $submissionKey2 = (string) Str::uuid();

        $this->actingAs($customer)->post(route('shop.cart.checkout'), [
            'submission_key' => $submissionKey2,
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'pricing_signature' => $quote2['signature'],
            'pricing_issued_at' => $quote2['issued_at'],
            'accepted_pricing_signature' => $quote2['signature'],
        ])->assertRedirect(route('dashboard'));

        $order2 = Order::query()->withoutGlobalScopes()->where('online_submission_key', $submissionKey2)->firstOrFail();
        $this->assertSame(8, $product->fresh()->stock_quantity);

        $this->actingAs($owner)->get(route('admin.fulfilment.index'))
            ->assertOk()
            ->assertSee($order2->order_number);

        $this->actingAs($owner)->get(route('admin.orders.show', $order2))
            ->assertOk()
            ->assertSee($order2->order_number);

        $this->actingAs($owner)->post(route('admin.fulfilment.transition', $order2), [
            'action' => FulfilmentAction::Confirm->value,
            'delivery_method' => DeliveryMethod::InternalDelivery->value,
            'submission_key' => (string) Str::uuid(),
        ])->assertRedirect(route('admin.orders.show', $order2));

        $this->assertSame(FulfilmentStatus::Confirmed, $order2->fresh()->fulfilment_status);
        $this->assertSame(OrderStatus::Processing, $order2->fresh()->status);

        // Once confirmed by Admin, customer self-cancellation is forbidden and stock stays 8
        $this->actingAs($customer)->post(route('orders.cancel', $order2))
            ->assertForbidden();
        $this->assertSame(FulfilmentStatus::Confirmed, $order2->fresh()->fulfilment_status);
        $this->assertSame(8, $product->fresh()->stock_quantity);
    }

    public function test_cart_checkout_enforces_promotions_coupons_usage_limits_and_cost_price_confidentiality(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $company = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['slug' => 'pawhaven'],
            ['name' => 'PawHaven', 'is_active' => true]
        );
        $category = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Promo Cat',
            'slug' => 'promo-cat',
            'is_active' => true,
        ]);

        $product = Product::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'product_category_id' => $category->id,
            'name' => 'Promo Kibble 2kg',
            'slug' => 'promo-kibble-2kg',
            'sku' => 'PROMO-KIB-2',
            'price_minor' => 2000,
            'stock_quantity' => 20,
            'is_published' => true,
            'is_featured' => true,
        ]);
        $product->forceFill(['cost_price_minor' => 777])->save();

        // Expired promotion must NOT apply
        Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Expired Promo',
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'minimum_purchase_minor' => 0,
            'priority' => 50,
            'sales_channel' => 'online',
            'is_active' => true,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
            'currency' => 'USD',
        ]);

        // Active online promotion: 10% off ($2.00 off $20.00 -> $18.00)
        $activePromo = Promotion::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Spring 10% Off',
            'discount_type' => 'percentage',
            'discount_value' => 1000,
            'minimum_purchase_minor' => 0,
            'priority' => 20,
            'sales_channel' => 'online',
            'stack_with_coupon' => true,
            'is_active' => true,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'currency' => 'USD',
        ]);

        // Active coupon: SAVE5 ($5.00 off, min purchase $30.00, per_customer_limit = 1)
        $coupon = Coupon::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'code' => 'SAVE5',
            'name' => 'Save $5',
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'minimum_purchase_minor' => 3000,
            'usage_limit' => 5,
            'per_customer_limit' => 1,
            'sales_channel' => 'online',
            'is_active' => true,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'currency' => 'USD',
        ]);

        // Cost price (777) must never leak on storefront HTML
        $this->get(route('shop.index'))->assertOk()->assertDontSee('cost_price_minor')->assertDontSee('777');
        $this->get(route('shop.show', $product->slug))->assertOk()->assertDontSee('cost_price_minor')->assertDontSee('777');

        // Qty 1 ($18.00 after 10% promo) is below SAVE5 minimum ($30.00) -> coupon rejected
        $this->actingAs($customer)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($customer)->postJson(route('shop.cart.quote'), ['coupon_code' => 'SAVE5'])
            ->assertStatus(422);

        // Qty 2 ($40.00 base - $4.00 promo = $36.00 >= $30.00) -> SAVE5 applies ($31.00 subtotal)
        $this->actingAs($customer)->patch(route('shop.cart.update', $product), ['quantity' => 2]);
        $quote = $this->actingAs($customer)->postJson(route('shop.cart.quote'), ['coupon_code' => 'SAVE5'])
            ->assertOk()
            ->json();

        $this->assertSame(400, $quote['promotion_discount_minor']);
        $this->assertSame(500, $quote['coupon_discount_minor']);
        $this->assertSame(3100, $quote['subtotal_minor']);
        $this->assertArrayNotHasKey('cost_price_minor', $quote);

        // If promotion is deactivated before checkout, stale quote signature is rejected
        $activePromo->forceFill(['is_active' => false])->save();
        $this->actingAs($customer)->post(route('shop.cart.checkout'), [
            'submission_key' => (string) Str::uuid(),
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'coupon_code' => 'SAVE5',
            'pricing_signature' => $quote['signature'],
            'pricing_issued_at' => $quote['issued_at'],
            'accepted_pricing_signature' => $quote['signature'],
        ])->assertSessionHasErrors('pricing_signature');
        $this->assertSame(0, Order::query()->withoutGlobalScopes()->count());

        // Re-enable promotion, re-quote, and place order -> DiscountRedemption recorded atomically
        $activePromo->forceFill(['is_active' => true])->save();
        $freshQuote = $this->actingAs($customer)->postJson(route('shop.cart.quote'), ['coupon_code' => 'SAVE5'])
            ->assertOk()
            ->json();

        $submissionKey = (string) Str::uuid();
        $this->actingAs($customer)->post(route('shop.cart.checkout'), [
            'submission_key' => $submissionKey,
            'customer_phone' => '+15550101234',
            'shipping_address' => '123 Pet Lane',
            'shipping_city' => 'Austin',
            'coupon_code' => 'SAVE5',
            'pricing_signature' => $freshQuote['signature'],
            'pricing_issued_at' => $freshQuote['issued_at'],
            'accepted_pricing_signature' => $freshQuote['signature'],
        ])->assertRedirect(route('dashboard'));

        $order = Order::query()->withoutGlobalScopes()->where('online_submission_key', $submissionKey)->firstOrFail();
        $this->assertSame(400, $order->promotion_discount_minor);
        $this->assertSame(500, $order->coupon_discount_minor);
        $this->assertSame(3100, $order->subtotal_minor);

        $this->assertDatabaseHas('discount_redemptions', [
            'order_id' => $order->id,
            'promotion_id' => $activePromo->id,
            'coupon_id' => $coupon->id,
            'customer_user_id' => $customer->id,
            'coupon_discount_minor' => 500,
        ]);

        // Per-customer limit (1) blocks reusing SAVE5 by the same customer
        $this->actingAs($customer)->post(route('shop.cart.add'), ['product_id' => $product->id, 'quantity' => 2]);
        $this->actingAs($customer)->postJson(route('shop.cart.quote'), ['coupon_code' => 'SAVE5'])
            ->assertStatus(422);
    }
}
