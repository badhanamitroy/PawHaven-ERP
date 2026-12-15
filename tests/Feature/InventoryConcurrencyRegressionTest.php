<?php

namespace Tests\Feature;

use App\Enums\FulfilmentAction;
use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\EmployeeSalesDeskService;
use App\Services\FulfilmentService;
use App\Services\InventoryMovementService;
use App\Services\PricingService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryConcurrencyRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private User $owner;

    private User $seller;

    private User $customer;

    private ProductCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $this->owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->owner->id,
            'company_id' => $this->company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        $this->branch = Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Concurrency Branch',
            'code' => 'CONC-BR',
            'is_active' => true,
        ]);

        $this->seller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->seller->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        $this->actingAs($this->owner);
        $this->category = ProductCategory::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Concurrency Category',
            'slug' => 'concurrency-category',
            'is_active' => true,
        ]);
    }

    public function test_opening_balance_race_recovers_safely_and_never_swallows_unrelated_db_errors(): void
    {
        $product = $this->createProduct('RACE-OPEN', 5);
        $reference = 'opening:product:'.$product->id;
        $desk = app(EmployeeSalesDeskService::class);
        $cust = ['customer_name' => $this->customer->name, 'customer_email' => $this->customer->email, 'customer_phone' => '01700000000'];

        // Simulate another concurrent transaction committing opening:product:{id} right before our INSERT.
        $injected = false;
        Event::listen('eloquent.creating: '.InventoryMovement::class, function (InventoryMovement $movement) use (&$injected, $reference, $product): void {
            if (! $injected && $movement->reference_key === $reference) {
                $injected = true;
                DB::table('inventory_movements')->insert([
                    'product_id' => $product->id,
                    'company_id' => $product->company_id,
                    'branch_id' => $product->branch_id,
                    'actor_user_id' => $this->owner->id,
                    'movement_type' => InventoryMovementType::Opening->value,
                    'quantity_delta' => 5,
                    'quantity_after' => 5,
                    'reference_key' => $reference,
                    'note' => 'Concurrent opening insert.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        try {
            $this->actingAs($this->seller);
            $order = $desk->createPosOrder($this->seller, [$product->id => 2], $cust, (string) Str::uuid());
            $this->assertSame(3, $product->fresh()->stock_quantity);
            $this->assertSame(1, InventoryMovement::query()->where('reference_key', $reference)->count());
            $this->assertSame(1, InventoryMovement::query()->where('order_id', $order->id)->count());
        } finally {
            Event::forget('eloquent.creating: '.InventoryMovement::class);
        }

        // Unrelated QueryException (no opening movement present) must NOT be swallowed.
        $product2 = $this->createProduct('RACE-ERR', 5);
        Event::listen('eloquent.creating: '.InventoryMovement::class, function (InventoryMovement $movement) use ($product2): void {
            if ($movement->reference_key === 'opening:product:'.$product2->id) {
                throw new QueryException(
                    'sqlite',
                    'insert into inventory_movements',
                    [],
                    new \PDOException('SQLSTATE[HY000]: General error: simulated disk failure'),
                );
            }
        });

        try {
            $this->actingAs($this->owner);
            $this->expectException(QueryException::class);
            app(InventoryMovementService::class)->recordOpening($product2, $this->owner);
        } finally {
            Event::forget('eloquent.creating: '.InventoryMovement::class);
        }
    }

    public function test_pos_and_online_checkouts_enforce_limited_stock_idempotency_and_unique_opening(): void
    {
        $posProduct = $this->createProduct('POS-LIM', 5);
        $desk = app(EmployeeSalesDeskService::class);
        $cust = ['customer_name' => $this->customer->name, 'customer_email' => $this->customer->email, 'customer_phone' => '01700000000'];

        $this->actingAs($this->seller);
        $o1 = $desk->createPosOrder($this->seller, [$posProduct->id => 2], $cust, (string) Str::uuid());
        $o2 = $desk->createPosOrder($this->seller, [$posProduct->id => 2], $cust, (string) Str::uuid());
        $this->assertNotSame($o1->id, $o2->id);
        $this->assertSame(1, $posProduct->fresh()->stock_quantity);

        try {
            $desk->createPosOrder($this->seller, [$posProduct->id => 2], $cust, (string) Str::uuid());
            $this->fail('Expected ValidationException for insufficient stock.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cart', $e->errors());
        }
        $this->assertSame(1, $posProduct->fresh()->stock_quantity);
        $this->assertSame(1, InventoryMovement::query()->where('reference_key', 'opening:product:'.$posProduct->id)->count());

        // Same POS submission key returns existing order without extra stock deduction.
        $dupKey = (string) Str::uuid();
        $dup1 = $desk->createPosOrder($this->seller, [$posProduct->id => 1], $cust, $dupKey);
        $dup2 = $desk->createPosOrder($this->seller, [$posProduct->id => 1], $cust, $dupKey);
        $this->assertSame($dup1->id, $dup2->id);
        $this->assertSame(0, $posProduct->fresh()->stock_quantity);

        // Online checkout limited stock (stock = 1).
        $onlineProduct = $this->createProduct('ONL-LIM', 1);
        $quoteResponse = $this->actingAs($this->customer)->postJson(route('orders.quote'), [
            'product_id' => $onlineProduct->id,
            'quantity' => 1,
        ])->assertOk();
        $sig = (string) $quoteResponse->json('signature');
        $issuedAt = (int) $quoteResponse->json('issued_at');

        $this->actingAs($this->customer)->post(route('orders.request'), [
            'product_id' => $onlineProduct->id,
            'quantity' => 1,
            'submission_key' => (string) Str::uuid(),
            'customer_phone' => '01700000000',
            'shipping_address' => '1 Online St',
            'shipping_city' => 'Dhaka',
            'pricing_signature' => $sig,
            'accepted_pricing_signature' => $sig,
            'pricing_issued_at' => $issuedAt,
        ])->assertRedirect(route('dashboard'));
        $this->assertSame(0, $onlineProduct->fresh()->stock_quantity);

        $this->actingAs($this->customer)->post(route('orders.request'), [
            'product_id' => $onlineProduct->id,
            'quantity' => 1,
            'submission_key' => (string) Str::uuid(),
            'customer_phone' => '01700000000',
            'shipping_address' => '1 Online St',
            'shipping_city' => 'Dhaka',
            'pricing_signature' => $sig,
            'accepted_pricing_signature' => $sig,
            'pricing_issued_at' => $issuedAt,
        ])->assertSessionHasErrors('quantity');
        $this->assertSame(0, $onlineProduct->fresh()->stock_quantity);
    }

    public function test_cancellation_restores_stock_once_and_failed_checkout_rolls_back_cleanly(): void
    {
        $productA = $this->createProduct('CAN-A', 3);
        $productB = $this->createProduct('IND-B', 5);
        $desk = app(EmployeeSalesDeskService::class);
        $fulfilment = app(FulfilmentService::class);
        $cust = ['customer_name' => $this->customer->name, 'customer_email' => $this->customer->email, 'customer_phone' => '01700000000'];

        $this->actingAs($this->seller);
        $orderA = $desk->createPosOrder($this->seller, [$productA->id => 2], $cust, (string) Str::uuid());
        $orderB = $desk->createPosOrder($this->seller, [$productB->id => 3], $cust, (string) Str::uuid());
        $this->assertSame(1, $productA->fresh()->stock_quantity);
        $this->assertSame(2, $productB->fresh()->stock_quantity);

        // First cancel restores stock once; second cancel fails cleanly without double restore.
        $this->actingAs($this->owner);
        $fulfilment->transition($orderA, $this->owner, FulfilmentAction::Cancel, [
            'submission_key' => (string) Str::uuid(),
            'cancelled_reason' => 'Cancel once.',
        ]);
        $this->assertSame(OrderStatus::Cancelled, $orderA->fresh()->status);
        $this->assertSame(3, $productA->fresh()->stock_quantity);

        try {
            $fulfilment->transition($orderA->fresh(), $this->owner, FulfilmentAction::Cancel, [
                'submission_key' => (string) Str::uuid(),
                'cancelled_reason' => 'Double cancel.',
            ]);
            $this->fail('Expected ValidationException on repeated cancellation.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame(3, $productA->fresh()->stock_quantity);

        // Subsequent checkout after cancellation succeeds.
        $this->actingAs($this->seller);
        $desk->createPosOrder($this->seller, [$productA->id => 2], $cust, (string) Str::uuid());
        $this->assertSame(1, $productA->fresh()->stock_quantity);

        // Failed checkout rolls back completely (no order, no movement, stock unchanged).
        $productFail = $this->createProduct('FAIL-RB', 4);
        $ordersBefore = Order::query()->withoutGlobalScopes()->count();
        $this->actingAs($this->seller);
        try {
            $desk->createPosOrder($this->seller, [$productFail->id => 2], $cust, (string) Str::uuid(), pricingSignature: str_repeat('a', 64));
            $this->fail('Expected ValidationException on invalid pricing signature.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pricing_signature', $e->errors());
        }
        $this->assertSame(4, $productFail->fresh()->stock_quantity);
        $this->assertSame($ordersBefore, Order::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, InventoryMovement::query()->where('product_id', $productFail->id)->count());
    }

    private function createProduct(string $sku, int $stock): Product
    {
        $this->actingAs($this->owner);

        return Product::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'product_category_id' => $this->category->id,
            'name' => 'Test '.$sku,
            'slug' => strtolower($sku).'-'.Str::lower(Str::random(6)),
            'sku' => $sku.'-'.strtoupper(Str::random(4)),
            'description' => 'Regression test product.',
            'price_minor' => 1500,
            'currency' => 'USD',
            'stock_quantity' => $stock,
            'low_stock_threshold' => 1,
            'is_published' => true,
            'is_physical' => true,
        ]);
    }
}
