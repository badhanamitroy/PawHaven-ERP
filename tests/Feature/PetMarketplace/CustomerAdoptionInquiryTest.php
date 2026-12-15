<?php

namespace Tests\Feature\PetMarketplace;

use App\Enums\AdoptionInquiryStatus;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\InAppNotification;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\BusinessAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerAdoptionInquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_unverified_user_cannot_submit_adoption_inquiry(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, PetListingStatus::Published);

        $this->post(route('listings.inquire', $listing), [
            'notes' => 'Guest inquiry attempt.',
        ])->assertRedirect(route('login'));

        $unverified = User::factory()->unverified()->create(['role' => 'customer']);
        $this->actingAs($unverified)->post(route('listings.inquire', $listing), [
            'notes' => 'Unverified inquiry attempt.',
        ])->assertRedirect(route('verification.notice'));
    }

    public function test_verified_customer_can_inquire_and_notify_coordinator_without_exposing_to_owner_directly(): void
    {
        [$company, $branch, $centralAdmin, $manager] = $this->seedBusinessBranchWithManager();
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, PetListingStatus::Published, $company, $branch);

        $response = $this->actingAs($applicant)->post(route('listings.inquire', $listing), [
            'notes' => 'We have a quiet home and would love to adopt.',
            'customer_phone' => '+8801700000001',
            'shipping_city' => 'Dhaka',
            'shipping_address' => 'Banani Road 11',
            'applicant_user_id' => $owner->id,
            'seller_id' => $applicant->id,
        ]);

        $inquiry = AdoptionInquiry::query()->where('pet_listing_id', $listing->id)->firstOrFail();
        $response->assertRedirect(route('customer.adoption-inquiries.show', $inquiry));

        $this->assertSame($applicant->id, $inquiry->applicant_user_id);
        $this->assertSame($manager->id, $inquiry->assigned_coordinator_id);
        $this->assertSame(AdoptionInquiryStatus::Pending, $inquiry->status);
        $this->assertCount(1, $inquiry->messages);
        $this->assertSame(AdoptionInquiryMessage::CHANNEL_APPLICANT, $inquiry->messages->first()->channel);
        $this->assertSame($applicant->id, $inquiry->messages->first()->sender_user_id);
        $this->assertDatabaseCount('orders', 0);

        // Assigned coordinator & Central Admin notified at admin.adoption-cases.show; Owner does NOT receive applicant's private message directly
        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $manager->id,
            'type' => 'adoption_inquiry.created',
            'action_url' => route('admin.adoption-cases.show', $inquiry, false),
        ]);
        $this->assertDatabaseMissing('in_app_notifications', [
            'recipient_user_id' => $owner->id,
            'type' => 'adoption_inquiry.created',
        ]);

        // Duplicate open inquiry redirects to existing conversation
        $this->actingAs($applicant)->post(route('listings.inquire', $listing), [
            'notes' => 'Duplicate click.',
        ])->assertRedirect(route('customer.adoption-inquiries.show', $inquiry));
        $this->assertDatabaseCount('adoption_inquiries', 1);
    }

    public function test_ineligible_listings_and_self_inquiry_are_rejected(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);

        $published = $this->createCustomerListing($owner, PetListingStatus::Published);
        $this->actingAs($owner)->post(route('listings.inquire', $published), [
            'notes' => 'Self inquiry attempt.',
        ])->assertRedirect();
        $this->assertDatabaseCount('adoption_inquiries', 0);

        foreach ([
            PetListingStatus::Draft,
            PetListingStatus::PendingReview,
            PetListingStatus::Paused,
            PetListingStatus::Completed,
            PetListingStatus::Removed,
        ] as $status) {
            $ineligible = $this->createCustomerListing($owner, $status);
            $this->actingAs($applicant)->post(route('listings.inquire', $ineligible), [
                'notes' => 'Ineligible status.',
            ])->assertStatus(400);
        }

        $suspendedOwner = User::factory()->create(['role' => 'customer', 'suspended_at' => now()]);
        $suspendedListing = $this->createCustomerListing($suspendedOwner, PetListingStatus::Published);
        $this->actingAs($applicant)->post(route('listings.inquire', $suspendedListing), [
            'notes' => 'Suspended owner.',
        ])->assertStatus(400);

        $seller = User::factory()->create(['role' => 'seller']);
        $saleListing = PetListing::factory()->for($seller, 'seller')->create([
            'status' => PetListingStatus::Published,
            'listing_type' => PetListingType::Sale,
            'owner_role' => 'seller',
        ]);
        $this->actingAs($applicant)->post(route('listings.inquire', $saleListing), [
            'notes' => 'Sale attempt.',
        ])->assertStatus(400);
    }

    public function test_seller_owned_adoption_listing_preserves_order_workflow(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $customer = User::factory()->create(['role' => 'customer']);
        $sellerAdoption = PetListing::factory()->for($seller, 'seller')->adoption()->create([
            'status' => PetListingStatus::Published,
        ]);

        $this->actingAs($customer)->post(route('listings.inquire', $sellerAdoption), [
            'customer_phone' => '+8801700000002',
            'shipping_city' => 'Dhaka',
            'shipping_address' => 'Gulshan 2',
            'notes' => 'Interested in adopting from seller shelter.',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('adoption_inquiries', 0);
    }

    public function test_privacy_idor_and_channel_isolation(): void
    {
        [$company, $branch, $centralAdmin, $manager] = $this->seedBusinessBranchWithManager();
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $outsider = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, PetListingStatus::Published, $company, $branch);

        $inquiry = $this->openInquiry($listing, $applicant, $manager);
        $inquiry->addChannelMessage($applicant, AdoptionInquiryMessage::CHANNEL_APPLICANT, 'Applicant secret note', 'applicant');
        $inquiry->addChannelMessage($owner, AdoptionInquiryMessage::CHANNEL_OWNER, 'Owner secret note', 'owner');

        $ownerResp = $this->actingAs($owner)->get(route('customer.adoption-inquiries.show', $inquiry));
        $ownerResp->assertOk();
        $ownerResp->assertSee('Owner secret note');
        $ownerResp->assertDontSee('Applicant secret note');

        $appResp = $this->actingAs($applicant)->get(route('customer.adoption-inquiries.show', $inquiry));
        $appResp->assertOk();
        $appResp->assertSee('Applicant secret note');
        $appResp->assertDontSee('Owner secret note');

        $this->actingAs($outsider)->get(route('customer.adoption-inquiries.show', $inquiry))->assertForbidden();
        $this->actingAs($outsider)->post(route('customer.adoption-inquiries.reply', $inquiry), ['body' => 'Intruder'])->assertForbidden();
        $this->actingAs($applicant)->get(route('seller.requests.index'))->assertForbidden();
    }

    public function test_xss_escaping_and_state_machine_restrictions_for_customers(): void
    {
        [$company, $branch, $centralAdmin, $manager] = $this->seedBusinessBranchWithManager();
        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, PetListingStatus::Published, $company, $branch);
        $inquiry = $this->openInquiry($listing, $applicant, $manager);

        $this->actingAs($owner)->post(route('customer.adoption-inquiries.reply', $inquiry), [
            'body' => '   ',
        ])->assertSessionHasErrors('body');

        $this->actingAs($manager)->post(route('admin.adoption-cases.reply', $inquiry), [
            'channel' => AdoptionInquiryMessage::CHANNEL_APPLICANT,
            'body' => '<script>alert("xss")</script>Hello!',
        ])->assertRedirect(route('admin.adoption-cases.show', $inquiry));

        $showResp = $this->actingAs($applicant)->get(route('customer.adoption-inquiries.show', $inquiry));
        $showResp->assertOk();
        $showResp->assertDontSee('<script>alert("xss")</script>', false);
        $showResp->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);

        // Neither customer can accept or decline
        $this->actingAs($applicant)->patch(route('customer.adoption-inquiries.status.update', $inquiry), ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($owner)->patch(route('customer.adoption-inquiries.status.update', $inquiry), ['status' => 'declined'])->assertForbidden();

        // Central Admin declines -> terminal, no further replies
        $this->actingAs($centralAdmin)->post(route('admin.adoption-cases.decide', $inquiry), [
            'decision' => 'declined',
            'decision_note' => 'Home check not ready.',
        ])->assertRedirect();

        $this->assertSame(AdoptionInquiryStatus::Declined, $inquiry->refresh()->status);
        $this->actingAs($applicant)->post(route('customer.adoption-inquiries.reply', $inquiry), [
            'body' => 'Please reconsider.',
        ])->assertForbidden();
    }

    public function test_moderation_notification_routes_customer_owner_to_customer_edit_page(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $listing = $this->createCustomerListing($owner, PetListingStatus::PendingReview);

        $this->actingAs($admin)->post(route('admin.marketplace.moderation.approve', $listing), [
            'note' => 'Looks great!',
        ])->assertRedirect(route('admin.marketplace.moderation.index'));

        $notification = InAppNotification::query()
            ->where('recipient_user_id', $owner->id)
            ->where('type', 'listing.moderated')
            ->firstOrFail();

        $this->assertSame(route('customer.adoptions.edit', $listing, false), $notification->action_url);
    }

    /**
     * @return array{0: Company, 1: Branch, 2: User, 3: User}
     */
    private function seedBusinessBranchWithManager(): array
    {
        $company = Company::query()->withoutGlobalScopes()->first() ?? Company::forceCreate([
            'name' => 'PawHaven',
            'slug' => 'pawhaven',
            'is_active' => true,
        ]);
        $branch = Branch::forceCreate([
            'company_id' => $company->id,
            'name' => 'Dhaka Branch',
            'code' => 'DHK-01',
            'is_active' => true,
        ]);
        $existingOwner = BusinessMembership::query()
            ->where('company_id', $company->id)
            ->where('role', BusinessAccessService::OWNER)
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->first();
        if ($existingOwner !== null) {
            $centralAdmin = User::query()->findOrFail($existingOwner->user_id);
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
        $manager = User::factory()->create(['role' => 'staff']);

        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        return [$company, $branch, $centralAdmin, $manager];
    }

    private function createCustomerListing(
        User $owner,
        PetListingStatus $status,
        ?Company $company = null,
        ?Branch $branch = null,
    ): PetListing {
        $category = PetCategory::factory()->create();
        $listing = PetListing::factory()
            ->for($owner, 'seller')
            ->for($category, 'petCategory')
            ->adoption()
            ->make(['status' => $status]);
        $listing->owner_role = 'customer';
        $listing->company_id = $company?->id;
        $listing->branch_id = $branch?->id;
        $listing->save();

        return $listing;
    }

    private function openInquiry(PetListing $listing, User $applicant, ?User $coordinator = null): AdoptionInquiry
    {
        $inquiry = new AdoptionInquiry([
            'applicant_phone' => '+8801700000000',
            'applicant_city' => 'Dhaka',
            'applicant_address' => 'Demo Road',
        ]);
        $inquiry->pet_listing_id = $listing->id;
        $inquiry->company_id = $listing->company_id;
        $inquiry->branch_id = $listing->branch_id;
        $inquiry->assigned_coordinator_id = $coordinator?->id;
        $inquiry->setAttribute('applicant_user_id', $applicant->id);
        $inquiry->last_message_at = now()->toImmutable();
        $inquiry->save();

        return $inquiry;
    }
}
