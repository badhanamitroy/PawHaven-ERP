<?php

namespace Tests\Feature\PetMarketplace;

use App\Enums\AdoptionInquiryStatus;
use App\Enums\ListingModerationActionType;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\BusinessAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerAdoptionFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_create_adoption_rescue_rehoming_but_not_sale(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->assertTrue(Gate::forUser($customer)->allows('create', PetListing::class));
        $this->assertTrue(Gate::forUser($customer)->allows('create', [PetListing::class, PetListingType::Adoption]));
        $this->assertTrue(Gate::forUser($customer)->allows('create', [PetListing::class, PetListingType::Rescue]));
        $this->assertTrue(Gate::forUser($customer)->allows('create', [PetListing::class, PetListingType::Rehoming]));
        $this->assertFalse(Gate::forUser($customer)->allows('create', [PetListing::class, PetListingType::Sale]));
    }

    public function test_owner_role_defaults_to_seller_and_is_not_mass_assignable(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = PetCategory::factory()->create();

        $listing = PetListing::create([
            'seller_id' => $customer->id,
            'owner_role' => 'customer',
            'pet_category_id' => $category->id,
            'title' => 'Mass Assignment Guard Test',
            'description' => 'Should ignore mass-assigned owner_role.',
            'listing_type' => PetListingType::Adoption,
            'price_minor' => 0,
            'location' => 'Dhaka',
            'status' => PetListingStatus::Draft,
        ]);

        $this->assertSame('seller', $listing->refresh()->owner_role);
    }

    public function test_customer_can_manage_only_their_own_customer_owned_adoption_listings(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);
        $seller = User::factory()->create(['role' => 'seller']);

        $customerListing = $this->createCustomerAdoptionListing($owner);
        $sellerListing = PetListing::factory()->for($seller, 'seller')->adoption()->create();

        $this->assertTrue(Gate::forUser($owner)->allows('update', $customerListing));
        $this->assertTrue(Gate::forUser($owner)->allows('delete', $customerListing));
        $this->assertFalse(Gate::forUser($otherCustomer)->allows('update', $customerListing));
        $this->assertFalse(Gate::forUser($otherCustomer)->allows('delete', $customerListing));
        $this->assertFalse(Gate::forUser($owner)->allows('update', $sellerListing));
        $this->assertFalse(Gate::forUser($seller)->allows('update', $customerListing));
    }

    public function test_customer_cannot_moderate_listings_and_guest_visibility_respects_suspension(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $listing = $this->createCustomerAdoptionListing($owner, PetListingStatus::PendingReview);

        $this->assertFalse(Gate::forUser($owner)->allows('moderate', $listing));
        $this->assertTrue(Gate::forUser($admin)->allows('moderate', $listing));

        try {
            $listing->moderate($owner, ListingModerationActionType::Approved);
            $this->fail('Customer must not be able to moderate listings.');
        } catch (AuthorizationException) {
            $this->assertSame(PetListingStatus::PendingReview, $listing->refresh()->status);
        }

        $listing->moderate($admin, ListingModerationActionType::Approved, 'Verified demo listing.');
        $this->assertTrue(Gate::forUser(null)->allows('view', $listing->refresh()));

        $owner->forceFill(['suspended_at' => now()])->save();
        $this->assertFalse(Gate::forUser(null)->allows('view', $listing->refresh()));
    }

    public function test_inquiry_participant_authorization_and_non_participant_denial(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $outsider = User::factory()->create(['role' => 'customer']);
        $company = Company::query()->withoutGlobalScopes()->first() ?? Company::forceCreate([
            'name' => 'PawHaven',
            'slug' => 'pawhaven',
            'is_active' => true,
        ]);
        $existingOwnerMembership = BusinessMembership::query()
            ->where('company_id', $company->id)
            ->where('role', BusinessAccessService::OWNER)
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->first();
        if ($existingOwnerMembership !== null) {
            $centralAdmin = User::query()->findOrFail($existingOwnerMembership->user_id);
        } else {
            $centralAdmin = User::factory()->create(['role' => 'admin']);
            BusinessMembership::create([
                'user_id' => $centralAdmin->id,
                'company_id' => $company->id,
                'branch_id' => null,
                'role' => BusinessAccessService::OWNER,
                'is_active' => true,
            ]);
        }
        $platformOnlyAdmin = User::factory()->create(['role' => 'admin']);

        $listing = $this->createCustomerAdoptionListing($owner, PetListingStatus::Published);
        $inquiry = $this->openInquiry($listing, $applicant);

        $this->assertTrue(Gate::forUser($owner)->allows('view', $inquiry));
        $this->assertTrue(Gate::forUser($applicant)->allows('view', $inquiry));
        $this->assertTrue(Gate::forUser($centralAdmin)->allows('view', $inquiry));
        $this->assertFalse(Gate::forUser($platformOnlyAdmin)->allows('view', $inquiry));
        $this->assertFalse(Gate::forUser($outsider)->allows('view', $inquiry));

        $this->assertTrue(Gate::forUser($owner)->allows('reply', $inquiry));
        $this->assertTrue(Gate::forUser($applicant)->allows('reply', $inquiry));
        $this->assertFalse(Gate::forUser($outsider)->allows('reply', $inquiry));

        $message = $inquiry->addMessage($owner, 'Thank you for your interest!');
        $this->assertSame($owner->id, $message->sender_user_id);
        $this->assertNotNull($inquiry->refresh()->last_message_at);

        $this->expectException(AuthorizationException::class);
        $inquiry->addMessage($outsider, 'Unauthorized message.');
    }

    public function test_self_inquiry_is_prevented(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerAdoptionListing($owner, PetListingStatus::Published);

        $this->expectException(ValidationException::class);
        $this->openInquiry($listing, $owner);
    }

    public function test_closed_and_withdrawn_inquiries_deny_replies_and_arbitrary_senders(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $outsider = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerAdoptionListing($owner, PetListingStatus::Published);

        $inquiry = $this->openInquiry($listing, $applicant);
        $inquiry->transitionStatus($applicant, AdoptionInquiryStatus::Withdrawn);

        $this->assertFalse(Gate::forUser($owner)->allows('reply', $inquiry->refresh()));
        $this->assertFalse(Gate::forUser($applicant)->allows('reply', $inquiry));

        try {
            $inquiry->addMessage($owner, 'Trying to reply after withdrawal.');
            $this->fail('Closed or withdrawn inquiry must deny replies.');
        } catch (AuthorizationException) {
            $this->assertCount(0, $inquiry->messages);
        }

        $company = Company::query()->withoutGlobalScopes()->first() ?? Company::forceCreate([
            'name' => 'PawHaven',
            'slug' => 'pawhaven',
            'is_active' => true,
        ]);
        $existingOwnerMembership = BusinessMembership::query()
            ->where('company_id', $company->id)
            ->where('role', BusinessAccessService::OWNER)
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->first();
        if ($existingOwnerMembership !== null) {
            $centralAdmin = User::query()->findOrFail($existingOwnerMembership->user_id);
        } else {
            $centralAdmin = User::factory()->create(['role' => 'admin']);
            BusinessMembership::create([
                'user_id' => $centralAdmin->id,
                'company_id' => $company->id,
                'branch_id' => null,
                'role' => BusinessAccessService::OWNER,
                'is_active' => true,
            ]);
        }

        $inquiry2 = $this->openInquiry($listing, $applicant);
        $inquiry2->transitionStatus($centralAdmin, AdoptionInquiryStatus::Closed);
        $this->assertFalse(Gate::forUser($applicant)->allows('reply', $inquiry2->refresh()));

        $this->expectException(ValidationException::class);
        $badMessage = new AdoptionInquiryMessage(['body' => 'Spoofed sender']);
        $badMessage->adoption_inquiry_id = $inquiry2->id;
        $badMessage->sender_user_id = $outsider->id;
        $badMessage->save();
    }

    public function test_inquiry_history_blocks_destructive_listing_deletion(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerAdoptionListing($owner, PetListingStatus::Published);
        $this->openInquiry($listing, $applicant);

        $this->expectException(QueryException::class);
        $listing->delete();
    }

    private function createCustomerAdoptionListing(
        User $owner,
        PetListingStatus $status = PetListingStatus::Draft,
    ): PetListing {
        $listing = PetListing::factory()
            ->for($owner, 'seller')
            ->adoption()
            ->make(['status' => $status]);
        $listing->owner_role = 'customer';
        $listing->save();

        return $listing;
    }

    private function openInquiry(PetListing $listing, User $applicant): AdoptionInquiry
    {
        $inquiry = new AdoptionInquiry([
            'applicant_phone' => '+8801700000000',
            'applicant_city' => 'Dhaka',
            'applicant_address' => '123 Demo Road',
        ]);
        $inquiry->pet_listing_id = $listing->id;
        $inquiry->applicant_user_id = $applicant->id;
        $inquiry->save();

        return $inquiry;
    }
}
