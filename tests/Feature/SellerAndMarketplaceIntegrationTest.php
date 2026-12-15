<?php

namespace Tests\Feature;

use App\Enums\ListingModerationActionType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Mail\ListingModeratedMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Branch;
use App\Models\Breed;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\ListingImage;
use App\Models\Order;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\CompanyConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesBusinessMemberships;
use Tests\TestCase;

class SellerAndMarketplaceIntegrationTest extends TestCase
{
    use CreatesBusinessMemberships;
    use RefreshDatabase;

    public function test_employee_seller_availability_toggle_blocks_pos_but_preserves_sales_history(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner, BusinessAccessService::OWNER);
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $branch = Branch::create([
            'company_id' => $company->id,
            'name' => 'Main Branch',
            'code' => 'MAIN-TEST',
            'address' => '100 Main St',
            'city' => 'Austin',
            'is_active' => true,
        ]);
        $employee = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $employee->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        app(CompanyConfigService::class)->setMany([
            'features.employee_seller_enabled' => false,
        ], (int) $company->id, $owner);

        // New Employee Seller membership assignment is blocked when disabled
        $newStaff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Services\BusinessMembershipService::class)->assign(
                $owner,
                $newStaff,
                $company,
                $branch->id,
                BusinessAccessService::EMPLOYEE_SELLER
            );
        } finally {
            // Existing employee seller preserves sales desk and sales history access
            $this->actingAs($employee)->get(route('admin.sales-desk.index'))->assertOk();
            $this->actingAs($employee)->get(route('admin.sales-reports.my'))->assertOk();
        }
    }

    public function test_marketplace_seller_availability_toggle_blocks_new_listings_and_submissions_but_preserves_existing(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner, BusinessAccessService::OWNER);
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $seller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $category = PetCategory::create(['name' => 'Dogs', 'slug' => 'dogs']);

        $published = PetListing::create([
            'seller_id' => $seller->id,
            'pet_category_id' => $category->id,
            'title' => 'Existing Published Pup',
            'description' => 'Healthy pup',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 25000,
            'location' => 'Austin, TX',
            'status' => PetListingStatus::Published,
        ]);

        $draft = PetListing::create([
            'seller_id' => $seller->id,
            'pet_category_id' => $category->id,
            'title' => 'Draft Pup',
            'description' => 'Draft pup details',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 20000,
            'location' => 'Austin, TX',
            'status' => PetListingStatus::Draft,
        ]);

        app(CompanyConfigService::class)->setMany([
            'features.marketplace_seller_enabled' => false,
        ], (int) $company->id, $owner);

        // New listing creation is blocked
        $this->actingAs($seller)->get(route('seller.listings.create'))->assertForbidden();

        // Submitting existing draft for review is blocked
        $this->actingAs($seller)->patch(route('seller.listings.status', $draft), [
            'action' => 'submit_review',
        ])->assertSessionHasErrors('status');
        $this->assertSame(PetListingStatus::Draft, $draft->fresh()->status);

        // Existing dashboard and published listing remain preserved
        $this->actingAs($seller)->get(route('seller.dashboard'))->assertOk();
        $this->get(route('listings.show', $published))->assertOk();
    }

    public function test_admin_can_suspend_and_reactivate_marketplace_seller_and_fail_closed(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $seller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $category = PetCategory::create(['name' => 'Cats', 'slug' => 'cats']);

        $listing = PetListing::create([
            'seller_id' => $seller->id,
            'pet_category_id' => $category->id,
            'title' => 'Tabby Kitten',
            'description' => 'Playful kitten',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 15000,
            'location' => 'Dallas, TX',
            'status' => PetListingStatus::Published,
        ]);

        // Staff cannot suspend seller
        $this->actingAs($staff)
            ->post(route('admin.users.suspend', $seller), ['reason' => 'Unauthorized attempt'])
            ->assertForbidden();

        // Admin suspends seller
        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $seller), ['reason' => 'Policy violation'])
            ->assertRedirect(route('admin.users.index'));

        $this->assertTrue($seller->fresh()->isSuspended());
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'user.seller.suspended',
            'user_id' => $admin->id,
        ]);

        // Suspended seller cannot access seller portal
        $this->actingAs($seller->fresh())->get(route('seller.dashboard'))->assertForbidden();

        // Suspended seller listing is hidden from public browse and detail, and purchase blocked
        $this->actingAs($customer)->get(route('listings.index'))->assertDontSee('Tabby Kitten');
        $this->actingAs($customer)->get(route('listings.show', $listing))->assertNotFound();
        $this->actingAs($customer)->post(route('listings.purchase', $listing), [
            'customer_phone' => '+15550001111',
            'shipping_address' => '123 Main',
            'shipping_city' => 'Dallas',
        ])->assertStatus(400);

        // Admin reactivates seller
        $this->actingAs($admin)
            ->post(route('admin.users.reactivate', $seller))
            ->assertRedirect(route('admin.users.index'));

        $this->assertFalse($seller->fresh()->isSuspended());
        $this->actingAs($seller->fresh())->get(route('seller.dashboard'))->assertOk();
        $this->get(route('listings.show', $listing))->assertOk();
    }

    public function test_seller_profile_earnings_image_removal_resume_and_cross_seller_idor(): void
    {
        Storage::fake('public');

        $sellerA = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $sellerB = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $category = PetCategory::create(['name' => 'Dogs', 'slug' => 'dogs']);
        $breed = Breed::create(['pet_category_id' => $category->id, 'name' => 'Corgi', 'slug' => 'corgi']);

        // Update Store Profile
        $this->actingAs($sellerA)->put(route('seller.profile.update'), [
            'name' => 'Sunny Paws Kennel',
            'city' => 'Austin, TX',
            'phone' => '+1 555 222 3333',
            'bio' => 'Family-raised companion dogs.',
        ])->assertRedirect();

        $listing = PetListing::create([
            'seller_id' => $sellerA->id,
            'pet_category_id' => $category->id,
            'breed_id' => $breed->id,
            'title' => 'Pembroke Corgi Pup',
            'description' => 'Socialized and healthy.',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 90000,
            'location' => 'Austin, TX',
            'status' => PetListingStatus::Published,
        ]);

        Storage::disk('public')->put('listings/test1.jpg', 'img');
        $image = ListingImage::create([
            'pet_listing_id' => $listing->id,
            'path' => 'listings/test1.jpg',
            'position' => 0,
        ]);

        // Public listing shows safe store bio & city, NOT seller email/phone
        $publicView = $this->get(route('listings.show', $listing));
        $publicView->assertOk();
        $publicView->assertSee('Sunny Paws Kennel');
        $publicView->assertSee('Family-raised companion dogs.');
        $publicView->assertDontSee($sellerA->email);
        $publicView->assertDontSee('+1 555 222 3333');

        // Seller B cannot delete Seller A's image (IDOR)
        $this->actingAs($sellerB)
            ->delete(route('seller.listings.images.destroy', [$listing, $image]))
            ->assertForbidden();
        $this->assertDatabaseHas('listing_images', ['id' => $image->id]);

        // Seller A can delete own image
        $this->actingAs($sellerA)
            ->delete(route('seller.listings.images.destroy', [$listing, $image]))
            ->assertRedirect();
        $this->assertDatabaseMissing('listing_images', ['id' => $image->id]);

        // Seller A can pause and resume listing
        $this->actingAs($sellerA)
            ->patch(route('seller.listings.status', $listing), ['action' => 'pause'])
            ->assertRedirect();
        $this->assertSame(PetListingStatus::Paused, $listing->fresh()->status);

        $this->actingAs($sellerA)
            ->patch(route('seller.listings.status', $listing), ['action' => 'resume'])
            ->assertRedirect();
        $this->assertSame(PetListingStatus::Published, $listing->fresh()->status);

        // Verified earnings on Seller Dashboard
        $this->actingAs($customer);
        Order::create([
            'order_number' => 'PET-EARN-1',
            'user_id' => $customer->id,
            'seller_id' => $sellerA->id,
            'pet_listing_id' => $listing->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '+15550009999',
            'shipping_address' => '100 Oak St',
            'shipping_city' => 'Austin',
            'status' => OrderStatus::Delivered,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 90000,
            'delivery_fee_minor' => 0,
            'total_minor' => 90000,
        ]);

        $dashboard = $this->actingAs($sellerA)->get(route('seller.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('900.00');
        $dashboard->assertSee('Store Profile');
        $dashboard->assertDontSee(route('admin.dashboard'));
    }

    public function test_buyer_inquiry_response_and_admin_moderation_takedown(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $staff = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        $seller = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $category = PetCategory::create(['name' => 'Cats', 'slug' => 'cats']);

        $adoption = PetListing::create([
            'seller_id' => $seller->id,
            'pet_category_id' => $category->id,
            'title' => 'Rescue Calico Cat',
            'description' => 'Gentle indoor cat looking for a home.',
            'listing_type' => PetListingType::Adoption,
            'price_minor' => 0,
            'location' => 'Austin, TX',
            'status' => PetListingStatus::Published,
        ]);

        // Customer submits adoption inquiry
        $this->actingAs($customer)->post(route('listings.inquire', $adoption), [
            'customer_phone' => '+15551112222',
            'shipping_address' => '55 Pine Rd',
            'shipping_city' => 'Austin',
            'notes' => 'Quiet home with sunny windows.',
        ])->assertRedirect(route('dashboard'));

        $order = Order::where('pet_listing_id', $adoption->id)->firstOrFail();

        // Seller responds to inquiry
        $this->actingAs($seller)->post(route('seller.requests.respond', $order), [
            'message' => 'We would love to schedule a meet and greet on Saturday.',
        ])->assertRedirect();

        $this->assertStringContainsString('schedule a meet and greet on Saturday', (string) $order->fresh()->notes);
        Mail::assertSent(OrderStatusUpdatedMail::class);

        // Staff cannot take down marketplace listings
        $this->actingAs($staff)->post(route('admin.marketplace.moderation.remove', $adoption), [
            'note' => 'Staff attempt',
        ])->assertForbidden();

        // Admin takes down published listing with reason & notifies seller
        $this->actingAs($admin)->post(route('admin.marketplace.moderation.remove', $adoption), [
            'note' => 'Reported duplicate listing.',
        ])->assertRedirect(route('admin.marketplace.listings.show', $adoption));

        $this->assertSame(PetListingStatus::Removed, $adoption->fresh()->status);
        $this->assertDatabaseHas('listing_moderation_actions', [
            'pet_listing_id' => $adoption->id,
            'action' => ListingModerationActionType::Removed->value,
            'note' => 'Reported duplicate listing.',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'listing.moderate.removed',
            'user_id' => $admin->id,
        ]);
        Mail::assertSent(ListingModeratedMail::class);

        // Seller cannot edit removed listing
        $this->actingAs($seller)->put(route('seller.listings.update', $adoption), [
            'title' => 'Attempted Edit',
            'listing_type' => 'adoption',
            'location' => 'Austin, TX',
            'description' => 'Trying to edit removed post.',
        ])->assertRedirect(route('seller.listings.index'));
        $this->assertSame('Rescue Calico Cat', $adoption->fresh()->title);
    }

    public function test_cross_seller_cross_customer_cross_branch_and_role_idor_isolation(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->grantCompanyWideShopAccess($owner, BusinessAccessService::OWNER);
        $company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();

        $branchA = Branch::create([
            'company_id' => $company->id,
            'name' => 'Branch Alpha',
            'code' => 'ALPHA-IDOR',
            'address' => '10 Alpha Way',
            'city' => 'Austin',
            'is_active' => true,
        ]);
        $branchB = Branch::create([
            'company_id' => $company->id,
            'name' => 'Branch Beta',
            'code' => 'BETA-IDOR',
            'address' => '20 Beta Way',
            'city' => 'Dallas',
            'is_active' => true,
        ]);

        $managerA = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $managerA->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        $employeeSeller = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $employeeSeller->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $sellerA = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $sellerB = User::factory()->create(['role' => 'seller', 'email_verified_at' => now()]);
        $customerA = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $customerB = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        $category = PetCategory::create(['name' => 'Birds', 'slug' => 'birds']);
        $listingA = PetListing::create([
            'seller_id' => $sellerA->id,
            'pet_category_id' => $category->id,
            'title' => 'Cockatiel Pair',
            'description' => 'Friendly hand-tamed pair.',
            'listing_type' => PetListingType::Sale,
            'price_minor' => 12000,
            'location' => 'Austin, TX',
            'status' => PetListingStatus::Published,
        ]);

        $this->actingAs($customerA);
        $petOrder = Order::create([
            'order_number' => 'PET-IDOR-1',
            'user_id' => $customerA->id,
            'seller_id' => $sellerA->id,
            'pet_listing_id' => $listingA->id,
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'customer_phone' => '+15551230000',
            'shipping_address' => '100 Customer Rd',
            'shipping_city' => 'Austin',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 12000,
            'delivery_fee_minor' => 0,
            'total_minor' => 12000,
        ]);

        // Cross-seller IDOR on Seller A's order/request
        $this->actingAs($sellerB)->get(route('seller.requests.show', $petOrder))->assertForbidden();
        $this->actingAs($sellerB)->patch(route('seller.requests.status', $petOrder), ['status' => 'processing'])->assertForbidden();
        $this->actingAs($sellerB)->patch(route('seller.requests.payment', $petOrder), ['payment_status' => 'paid'])->assertForbidden();
        $this->actingAs($sellerB)->post(route('seller.requests.respond', $petOrder), ['message' => 'Hijack'])->assertForbidden();

        // Cross-customer IDOR on Customer A's pet order cancellation
        $this->actingAs($customerB)->post(route('orders.cancel', $petOrder))->assertForbidden();

        // Cross-branch IDOR: Manager A (Branch A) cannot view or manage Branch B's order
        $this->actingAs($owner);
        $branchBOrder = Order::create([
            'order_number' => 'BRB-IDOR-1',
            'company_id' => $company->id,
            'branch_id' => $branchB->id,
            'user_id' => $customerA->id,
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'customer_phone' => '+15551230001',
            'shipping_address' => '200 Beta St',
            'shipping_city' => 'Dallas',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cod',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => 5000,
            'delivery_fee_minor' => 0,
            'total_minor' => 5000,
        ]);

        $this->actingAs($managerA)->get(route('admin.orders.show', $branchBOrder))->assertNotFound();

        // Role boundary isolation: Employee Seller cannot enter Marketplace Seller portal;
        // Marketplace Seller cannot enter company POS / admin / branch reports
        $this->actingAs($employeeSeller)->get(route('seller.dashboard'))->assertForbidden();
        $this->actingAs($sellerA)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($sellerA)->get(route('admin.sales-desk.index'))->assertForbidden();
        $this->actingAs($sellerA)->get(route('admin.sales-reports.branch'))->assertForbidden();
    }
}
