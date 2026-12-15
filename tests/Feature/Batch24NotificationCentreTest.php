<?php

namespace Tests\Feature;

use App\Enums\DeliveryMethod;
use App\Enums\FulfilmentAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Mail\ListingModeratedMail;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\InAppNotification;
use App\Models\Order;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\FulfilmentService;
use App\Services\InAppNotificationService;
use App\Services\InventoryMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class Batch24NotificationCentreTest extends TestCase
{
    use RefreshDatabase;

    private function resetCompanyFixture(): Company
    {
        InAppNotification::query()->delete();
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
                'name' => 'Notif Pet Co',
                'slug' => 'notif-pet-co',
                'contact_email' => 'owner@notifpet.test',
                'is_active' => true,
            ]);

            return $company->fresh();
        }

        return Company::query()->create([
            'name' => 'Notif Pet Co',
            'slug' => 'notif-pet-co',
            'contact_email' => 'owner@notifpet.test',
            'is_active' => true,
        ]);
    }

    public function test_role_isolation_ownership_inactive_membership_and_safe_urls(): void
    {
        $company = $this->resetCompanyFixture();
        $branchA = Branch::query()->create(['company_id' => $company->id, 'name' => 'Branch A', 'code' => 'BR-A', 'is_active' => true]);
        $branchB = Branch::query()->create(['company_id' => $company->id, 'name' => 'Branch B', 'code' => 'BR-B', 'is_active' => true]);

        $owner = User::factory()->create(['role' => 'admin', 'name' => 'Shop Owner']);
        BusinessMembership::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        $secondaryAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Secondary Platform Admin']);

        $managerA = User::factory()->create(['role' => 'staff', 'name' => 'Manager A']);
        $membershipManagerA = BusinessMembership::query()->create([
            'user_id' => $managerA->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $managerB = User::factory()->create(['role' => 'staff', 'name' => 'Manager B']);
        BusinessMembership::query()->create([
            'user_id' => $managerB->id,
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $sellerA = User::factory()->create(['role' => 'seller', 'name' => 'Seller A']);
        $sellerB = User::factory()->create(['role' => 'seller', 'name' => 'Seller B']);

        $customerA = User::factory()->create([
            'role' => 'customer',
            'name' => 'Customer A',
            'notification_preferences' => [
                'order_updates' => false,
                'adoption_alerts' => false,
                'saved_pet_updates' => false,
                'tips_and_offers' => false,
            ],
        ]);
        $customerB = User::factory()->create(['role' => 'customer', 'name' => 'Customer B']);

        $this->actingAs($owner);
        $orderA = Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'user_id' => $customerA->id,
            'order_number' => 'PH-NTF-A1',
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'shipping_address' => '123 Road',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 2000,
            'delivery_fee_minor' => 0,
            'total_minor' => 2000,
        ]);
        $orderB = Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'user_id' => $customerB->id,
            'order_number' => 'PH-NTF-B1',
            'customer_name' => $customerB->name,
            'customer_email' => $customerB->email,
            'shipping_address' => '456 Road',
            'shipping_city' => 'Chattogram',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 3000,
            'delivery_fee_minor' => 0,
            'total_minor' => 3000,
        ]);

        $service = app(InAppNotificationService::class);
        $service->notifyShopOrderCreated($orderA);
        $service->notifyShopOrderCreated($orderB);

        // Platform-only listing alert
        $petCat = PetCategory::query()->create(['name' => 'Dogs', 'slug' => 'dogs', 'is_active' => true]);
        $listingA = PetListing::query()->create([
            'seller_id' => $sellerA->id,
            'pet_category_id' => $petCat->id,
            'title' => 'Golden Pup',
            'description' => 'Playful',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 50000,
            'location' => 'Dhaka',
            'status' => PetListingStatus::PendingReview,
        ]);
        $service->notifyListingSubmittedForReview($listingA);

        // 1. Shop Owner sees both company orders + platform alert
        $this->actingAs($owner);
        $ownerFeed = $this->getJson(route('notifications.feed'))->assertOk()->json();
        $this->assertSame(3, $ownerFeed['unread_count']);

        // 2. Secondary Platform Admin sees ONLY platform alert, NEVER Shop Owner business orders
        $this->actingAs($secondaryAdmin);
        $secFeed = $this->getJson(route('notifications.feed'))->assertOk()->json();
        $this->assertSame(1, $secFeed['unread_count']);
        $this->assertSame('Listing awaiting moderation', $secFeed['items'][0]['title']);

        // 3. Manager A sees ONLY Branch A order, NEVER Branch B order or platform listing alert
        $this->actingAs($managerA);
        $mgrAFeed = $this->getJson(route('notifications.feed'))->assertOk()->json();
        $this->assertSame(1, $mgrAFeed['unread_count']);
        $this->assertSame('New order PH-NTF-A1', $mgrAFeed['items'][0]['title']);

        // 4. Customer A receives order notification despite email preference = false, and cannot access Customer B's
        $this->actingAs($customerA);
        $custAFeed = $this->getJson(route('notifications.feed'))->assertOk()->json();
        $this->assertSame(1, $custAFeed['unread_count']);
        $this->assertSame('Order PH-NTF-A1 placed', $custAFeed['items'][0]['title']);

        $custBNotif = InAppNotification::query()->where('recipient_user_id', $customerB->id)->firstOrFail();
        $this->postJson(route('notifications.read', $custBNotif))->assertNotFound();
        $this->get(route('notifications.open', $custBNotif))->assertNotFound();

        // Mark read and mark all read
        $custANotifId = $custAFeed['items'][0]['id'];
        $this->postJson(route('notifications.read', $custANotifId))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->get(route('notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('No notifications found');

        // 5. Unsafe external redirect prevention
        $evilNotif = InAppNotification::query()->create([
            'recipient_user_id' => $customerA->id,
            'category' => 'orders',
            'type' => 'test.external',
            'severity' => 'info',
            'title' => 'Safe fallback test',
            'body' => 'Testing external URL sanitization.',
            'action_url' => 'https://evil.example.test/phish',
        ]);
        $this->get(route('notifications.open', $evilNotif))
            ->assertRedirect(route('notifications.index'));

        // 6. Inactive membership & inactive branch hide historical branch notifications immediately
        $this->actingAs($managerA);
        $membershipManagerA->update(['is_active' => false]);
        $this->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('items', []);

        $membershipManagerA->update(['is_active' => true]);
        $branchA->update(['is_active' => false]);
        $this->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // 7. Seller isolation: Seller B cannot see Seller A moderation notification
        Mail::fake();
        $this->actingAs($secondaryAdmin);
        $this->post(route('admin.marketplace.moderation.approve', $listingA), ['note' => 'Approved'])->assertRedirect();
        Mail::assertSent(ListingModeratedMail::class);

        $this->actingAs($sellerA);
        $this->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', 'Listing approved');

        $this->actingAs($sellerB);
        $this->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_low_stock_threshold_crossing_replenishment_reset_dedupe_and_rollback(): void
    {
        $company = $this->resetCompanyFixture();
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'Stock Branch', 'code' => 'STK-1', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'admin']);
        BusinessMembership::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);
        $manager = User::factory()->create(['role' => 'staff']);
        BusinessMembership::query()->create([
            'user_id' => $manager->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $this->actingAs($owner);
        $category = ProductCategory::query()->create([
            'company_id' => $company->id,
            'name' => 'Food',
            'slug' => 'food',
            'is_active' => true,
        ]);
        $product = Product::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'product_category_id' => $category->id,
            'name' => 'Threshold Kibble',
            'slug' => 'threshold-kibble',
            'sku' => 'THR-01',
            'price_minor' => 1500,
            'stock_quantity' => 10,
            'low_stock_threshold' => 4,
            'is_published' => true,
        ]);

        $inventory = app(InventoryMovementService::class);

        // 1. Cross from 10 -> 4 (at threshold): creates 1 alert for Owner + 1 for Manager
        $inventory->adjustToQuantity($product->fresh(), $owner, 4, 'Drop to threshold', (string) Str::uuid());
        $this->assertSame(1, InAppNotification::query()->where('recipient_user_id', $manager->id)->count());

        // 2. Drop further 4 -> 2 while still <= threshold: NO duplicate alert
        $inventory->adjustToQuantity($product->fresh(), $owner, 2, 'Still below threshold', (string) Str::uuid());
        $this->assertSame(1, InAppNotification::query()->where('recipient_user_id', $manager->id)->count());

        // 3. Replenish above threshold 2 -> 9, then cross again 9 -> 3: NEW episode creates 2nd alert
        $inventory->adjustToQuantity($product->fresh(), $owner, 9, 'Restocked', (string) Str::uuid());
        $inventory->adjustToQuantity($product->fresh(), $owner, 3, 'Second drop', (string) Str::uuid());
        $this->assertSame(2, InAppNotification::query()->where('recipient_user_id', $manager->id)->count());

        // 4. Dedupe key idempotency
        $service = app(InAppNotificationService::class);
        $service->send($manager, 'orders', 'test.dedupe', 'Title', 'Body', null, $company->id, $branch->id, 'info', [], 'same-key');
        $service->send($manager, 'orders', 'test.dedupe', 'Title', 'Body', null, $company->id, $branch->id, 'info', [], 'same-key');
        $this->assertSame(3, InAppNotification::query()->where('recipient_user_id', $manager->id)->count());

        // 5. Transaction rollback does NOT create notification
        try {
            DB::transaction(function () use ($service, $manager, $company, $branch): void {
                $service->send($manager, 'orders', 'test.rollback', 'Should Not Exist', 'Rollback', null, $company->id, $branch->id, 'info', [], 'rollback-key');
                throw new RuntimeException('Simulated rollback');
            });
        } catch (RuntimeException) {
            // expected
        }
        $this->assertSame(0, InAppNotification::query()->where('dedupe_key', 'rollback-key')->count());

        // 6. Fulfilment transition notifies customer & mark-all-read clears all
        $customer = User::factory()->create(['role' => 'customer']);
        $order = Order::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'user_id' => $customer->id,
            'order_number' => 'PH-FUL-1',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'shipping_address' => 'Road 1',
            'shipping_city' => 'Dhaka',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 1500,
            'delivery_fee_minor' => 0,
            'total_minor' => 1500,
        ]);
        app(FulfilmentService::class)->transition($order, $owner, FulfilmentAction::Confirm, [
            'submission_key' => (string) Str::uuid(),
            'delivery_method' => DeliveryMethod::cases()[0]->value,
        ]);
        $this->assertSame(1, InAppNotification::query()->where('recipient_user_id', $customer->id)->count());

        $this->actingAs($manager);
        $this->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}
