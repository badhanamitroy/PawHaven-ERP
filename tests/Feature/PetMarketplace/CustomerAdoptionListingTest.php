<?php

namespace Tests\Feature\PetMarketplace;

use App\Enums\ListingModerationActionType;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Models\ListingImage;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerAdoptionListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_save_draft_and_submit_adoption_rescue_rehoming_for_moderation(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = PetCategory::factory()->create();

        $response = $this->actingAs($customer)->post(route('customer.adoptions.store'), [
            'title' => 'Demo Cat Draft',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'DEMO LISTING — Illustrative image. Not a real animal adoption offer.',
            'action' => 'draft',
        ]);

        $response->assertRedirect(route('customer.adoptions.index'));
        $draft = PetListing::query()->where('title', 'Demo Cat Draft')->firstOrFail();
        $this->assertSame($customer->id, $draft->seller_id);
        $this->assertSame('customer', $draft->owner_role);
        $this->assertSame(0, $draft->price_minor);
        $this->assertSame(PetListingStatus::Draft, $draft->status);
        $this->assertSame(PetListingType::Adoption, $draft->listing_type);

        foreach (['rescue', 'rehoming'] as $type) {
            $submitResp = $this->actingAs($customer)->post(route('customer.adoptions.store'), [
                'title' => "Demo {$type} Post",
                'pet_category_id' => $category->id,
                'listing_type' => $type,
                'location' => 'Chattogram',
                'description' => 'DEMO LISTING — Illustrative image. Not a real animal adoption offer.',
                'action' => 'submit',
            ]);
            $submitResp->assertRedirect(route('customer.adoptions.index'));
            $submitted = PetListing::query()->where('title', "Demo {$type} Post")->firstOrFail();
            $this->assertSame(PetListingStatus::PendingReview, $submitted->status);
            $this->assertSame('customer', $submitted->owner_role);
        }
    }

    public function test_customer_cannot_create_sale_force_status_spoof_owner_or_set_nonzero_price(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $otherUser = User::factory()->create(['role' => 'customer']);
        $category = PetCategory::factory()->create();

        $saleResp = $this->actingAs($customer)->post(route('customer.adoptions.store'), [
            'title' => 'Attempted Sale Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'sale',
            'location' => 'Dhaka',
            'description' => 'Should be rejected.',
            'action' => 'submit',
        ]);
        $saleResp->assertSessionHasErrors('listing_type');

        $tamperResp = $this->actingAs($customer)->post(route('customer.adoptions.store'), [
            'title' => 'Tamper Guard Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'Testing server-side assignment.',
            'action' => 'draft',
            'status' => 'published',
            'owner_role' => 'seller',
            'seller_id' => $otherUser->id,
            'price_minor' => 99900,
            'price' => 999,
        ]);

        $tamperResp->assertRedirect(route('customer.adoptions.index'));
        $listing = PetListing::query()->where('title', 'Tamper Guard Listing')->firstOrFail();
        $this->assertSame($customer->id, $listing->seller_id);
        $this->assertSame('customer', $listing->owner_role);
        $this->assertSame(0, $listing->price_minor);
        $this->assertSame(PetListingStatus::Draft, $listing->status);
    }

    public function test_customer_can_edit_resubmit_pause_resume_complete_and_respect_ownership(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);
        $seller = User::factory()->create(['role' => 'seller']);
        $admin = User::factory()->create(['role' => 'admin']);
        $category = PetCategory::factory()->create();

        $listing = $this->createCustomerListing($owner, $category, PetListingStatus::PendingReview);
        $listing->moderate($admin, ListingModerationActionType::Rejected, 'Add clearer description.');

        // Owner can edit and resubmit rejected listing
        $this->actingAs($owner)->put(route('customer.adoptions.update', $listing), [
            'title' => 'Updated Demo Post',
            'pet_category_id' => $category->id,
            'listing_type' => 'rehoming',
            'location' => 'Sylhet',
            'description' => 'Updated detailed care notes.',
            'action' => 'submit',
        ])->assertRedirect(route('customer.adoptions.index'));

        $this->assertSame(PetListingStatus::PendingReview, $listing->refresh()->status);
        $this->assertSame('Updated Demo Post', $listing->title);

        // Admin approves -> owner can pause, resume, mark completed
        $listing->moderate($admin, ListingModerationActionType::Approved);

        $this->actingAs($owner)->patch(route('customer.adoptions.status.update', $listing), [
            'action' => 'pause',
        ])->assertRedirect();
        $this->assertSame(PetListingStatus::Paused, $listing->refresh()->status);

        $this->actingAs($owner)->patch(route('customer.adoptions.status.update', $listing), [
            'action' => 'resume',
        ])->assertRedirect();
        $this->assertSame(PetListingStatus::Published, $listing->refresh()->status);

        $this->actingAs($owner)->patch(route('customer.adoptions.status.update', $listing), [
            'action' => 'mark_completed',
        ])->assertRedirect();
        $this->assertSame(PetListingStatus::Completed, $listing->refresh()->status);

        // Cross-customer and seller-owned boundaries
        $sellerListing = PetListing::factory()->for($seller, 'seller')->adoption()->create();

        $this->actingAs($otherCustomer)->get(route('customer.adoptions.edit', $listing))->assertForbidden();
        $this->actingAs($otherCustomer)->put(route('customer.adoptions.update', $listing), [
            'title' => 'Hijack',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'Hijack',
        ])->assertForbidden();
        $this->actingAs($otherCustomer)->delete(route('customer.adoptions.destroy', $listing))->assertForbidden();
        $this->actingAs($owner)->get(route('customer.adoptions.edit', $sellerListing))->assertForbidden();

        // Customer cannot access seller-only routes
        $this->actingAs($owner)->get(route('seller.listings.create'))->assertForbidden();
    }

    public function test_removed_listing_cannot_be_modified_or_resubmitted(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $category = PetCategory::factory()->create();

        $listing = $this->createCustomerListing($owner, $category, PetListingStatus::PendingReview);
        $listing->moderate($admin, ListingModerationActionType::Removed, 'Policy violation.');

        $this->actingAs($owner)->put(route('customer.adoptions.update', $listing), [
            'title' => 'Try Bypass Removed',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'Should stay removed.',
            'action' => 'submit',
        ])->assertRedirect(route('customer.adoptions.index'));

        $this->assertSame(PetListingStatus::Removed, $listing->refresh()->status);
        $this->assertNotSame('Try Bypass Removed', $listing->title);
    }

    public function test_image_upload_validation_limits_and_safe_deletion(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);
        $category = PetCategory::factory()->create();

        $validPhoto = UploadedFile::fake()->image('pet1.jpg', 800, 600);
        $this->actingAs($owner)->post(route('customer.adoptions.store'), [
            'title' => 'Photo Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'Has valid image.',
            'action' => 'draft',
            'images' => [$validPhoto],
        ])->assertRedirect(route('customer.adoptions.index'));

        $listing = PetListing::query()->where('title', 'Photo Listing')->firstOrFail();
        $this->assertCount(1, $listing->images);
        /** @var ListingImage $storedImage */
        $storedImage = $listing->images->first();
        Storage::disk('public')->assertExists($storedImage->path);

        // SVG rejected
        $svg = UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml');
        $this->actingAs($owner)->put(route('customer.adoptions.update', $listing), [
            'title' => 'Photo Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'SVG attempt.',
            'images' => [$svg],
        ])->assertSessionHasErrors('images.0');

        // Oversized (>2MB) rejected
        $tooBig = UploadedFile::fake()->image('huge.jpg', 800, 600)->size(2500);
        $this->actingAs($owner)->put(route('customer.adoptions.update', $listing), [
            'title' => 'Photo Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'Too large.',
            'images' => [$tooBig],
        ])->assertSessionHasErrors('images.0');

        // Exceeding max 5 images rejected (1 existing + 5 new = 6)
        $fiveMore = array_map(
            fn (int $i) => UploadedFile::fake()->image("p{$i}.png", 400, 400),
            range(1, 5),
        );
        $this->actingAs($owner)->put(route('customer.adoptions.update', $listing), [
            'title' => 'Photo Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'adoption',
            'location' => 'Dhaka',
            'description' => 'Too many images.',
            'images' => $fiveMore,
        ])->assertSessionHasErrors('images');

        // Cross-listing / cross-customer image IDOR denied
        $otherListing = $this->createCustomerListing($otherCustomer, $category, PetListingStatus::Draft);
        $this->actingAs($otherCustomer)
            ->delete(route('customer.adoptions.images.destroy', [$listing, $storedImage]))
            ->assertForbidden();
        $this->actingAs($otherCustomer)
            ->delete(route('customer.adoptions.images.destroy', [$otherListing, $storedImage]))
            ->assertNotFound();

        // Owner deletes image -> DB and storage both cleaned
        $this->actingAs($owner)
            ->delete(route('customer.adoptions.images.destroy', [$listing, $storedImage]))
            ->assertRedirect();
        $this->assertDatabaseMissing('listing_images', ['id' => $storedImage->id]);
        Storage::disk('public')->assertMissing($storedImage->path);
    }

    public function test_seller_listing_creation_requires_category_and_preserves_lifecycle(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $category = PetCategory::factory()->create();

        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'title' => 'Missing Category',
            'listing_type' => 'sale',
            'price' => '150.00',
            'location' => 'Dhaka',
            'description' => 'Should fail without category.',
            'action' => 'draft',
        ])->assertSessionHasErrors('pet_category_id');

        $this->actingAs($seller)->post(route('seller.listings.store'), [
            'title' => 'Valid Seller Listing',
            'pet_category_id' => $category->id,
            'listing_type' => 'sale',
            'price' => '150.00',
            'location' => 'Dhaka',
            'description' => 'Valid seller listing.',
            'action' => 'submit',
        ])->assertRedirect(route('seller.listings.index'));

        $sellerListing = PetListing::query()->where('title', 'Valid Seller Listing')->firstOrFail();
        $this->assertSame('seller', $sellerListing->owner_role);
        $this->assertSame(PetListingStatus::PendingReview, $sellerListing->status);
    }

    private function createCustomerListing(
        User $owner,
        PetCategory $category,
        PetListingStatus $status,
    ): PetListing {
        $listing = PetListing::factory()
            ->for($owner, 'seller')
            ->for($category, 'petCategory')
            ->adoption()
            ->make(['status' => $status]);
        $listing->owner_role = 'customer';
        $listing->save();

        return $listing;
    }
}
