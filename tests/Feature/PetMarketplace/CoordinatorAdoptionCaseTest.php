<?php

namespace Tests\Feature\PetMarketplace;

use App\Enums\AdoptionInquiryStatus;
use App\Enums\PetListingStatus;
use App\Models\AdoptionInquiry;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\PetCategory;
use App\Models\PetListing;
use App\Models\User;
use App\Services\AdoptionCaseService;
use App\Services\BusinessAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CoordinatorAdoptionCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_unassigned_branch_notifies_central_admin_and_reassignment_records_history(): void
    {
        $company = $this->resolveCompany();
        $branch = $this->createBranch($company, 'Branch Main', 'BR-1');
        $centralAdmin = $this->createCentralAdmin($company);
        $manager = $this->createBranchManager($company, $branch);

        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, $company, $branch);

        $branchWithoutManager = $this->createBranch($company, 'Branch Unmanaged', 'BR-2');
        $unassignedListing = $this->createCustomerListing($owner, $company, $branchWithoutManager);

        $this->actingAs($applicant)->post(route('listings.inquire', $unassignedListing), [
            'notes' => 'Application for unassigned branch.',
        ])->assertRedirect();

        $inquiry = AdoptionInquiry::query()->where('pet_listing_id', $unassignedListing->id)->firstOrFail();
        $this->assertNull($inquiry->assigned_coordinator_id);
        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $centralAdmin->id,
            'type' => 'adoption_inquiry.unassigned',
            'action_url' => route('admin.adoption-cases.show', $inquiry, false),
        ]);

        // Cross-branch manager cannot be assigned to branchWithoutManager
        $this->actingAs($centralAdmin)->post(route('admin.adoption-cases.assign', $inquiry), [
            'coordinator_id' => $manager->id,
            'reason' => 'Cross-branch attempt',
        ])->assertSessionHasErrors('coordinator_id');

        // Reassign on $branch works and records history
        $this->actingAs($applicant)->post(route('listings.inquire', $listing), [
            'notes' => 'Application for managed branch.',
        ])->assertRedirect();
        $managedInquiry = AdoptionInquiry::query()->where('pet_listing_id', $listing->id)->firstOrFail();
        $this->assertSame($manager->id, $managedInquiry->assigned_coordinator_id);
        $this->assertDatabaseHas('adoption_case_assignments', [
            'adoption_inquiry_id' => $managedInquiry->id,
            'new_coordinator_id' => $manager->id,
        ]);

        $manager2 = $this->createBranchManager($company, $branch);
        $this->actingAs($centralAdmin)->post(route('admin.adoption-cases.assign', $managedInquiry), [
            'coordinator_id' => $manager2->id,
            'reason' => 'Workload balancing',
        ])->assertRedirect();

        $this->assertSame($manager2->id, $managedInquiry->refresh()->assigned_coordinator_id);
        $this->assertDatabaseHas('adoption_case_assignments', [
            'adoption_inquiry_id' => $managedInquiry->id,
            'previous_coordinator_id' => $manager->id,
            'new_coordinator_id' => $manager2->id,
            'assigned_by_user_id' => $centralAdmin->id,
            'reason' => 'Workload balancing',
        ]);
    }

    public function test_branch_manager_isolation_platform_admin_and_employee_seller_boundaries(): void
    {
        $company = $this->resolveCompany();
        $branchA = $this->createBranch($company, 'Branch A', 'BR-A');
        $branchB = $this->createBranch($company, 'Branch B', 'BR-B');
        $centralAdmin = $this->createCentralAdmin($company);
        $managerA = $this->createBranchManager($company, $branchA);
        $managerB = $this->createBranchManager($company, $branchB);
        $platformOnlyAdmin = User::factory()->create(['role' => 'admin']);
        $employeeSeller = User::factory()->create(['role' => 'staff']);
        BusinessMembership::create([
            'user_id' => $employeeSeller->id,
            'company_id' => $company->id,
            'branch_id' => $branchA->id,
            'role' => BusinessAccessService::EMPLOYEE_SELLER,
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listingA = $this->createCustomerListing($owner, $company, $branchA);

        $this->actingAs($applicant)->post(route('listings.inquire', $listingA), [
            'notes' => 'Branch A inquiry.',
        ])->assertRedirect();
        $caseA = AdoptionInquiry::query()->where('pet_listing_id', $listingA->id)->firstOrFail();

        $this->actingAs($centralAdmin)->get(route('admin.adoption-cases.show', $caseA))->assertOk();
        $this->actingAs($managerA)->get(route('admin.adoption-cases.show', $caseA))->assertOk();
        $this->actingAs($managerB)->get(route('admin.adoption-cases.show', $caseA))->assertForbidden();
        $this->actingAs($platformOnlyAdmin)->get(route('admin.adoption-cases.show', $caseA))->assertForbidden();
        $this->actingAs($employeeSeller)->get(route('admin.adoption-cases.show', $caseA))->assertForbidden();

        // Suspended manager loses access
        $managerA->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($managerA)->get(route('admin.adoption-cases.show', $caseA))->assertForbidden();
    }

    public function test_coordinator_relay_internal_notes_privacy_and_recommendation(): void
    {
        $company = $this->resolveCompany();
        $branch = $this->createBranch($company, 'Branch Main', 'BR-1');
        $centralAdmin = $this->createCentralAdmin($company);
        $manager = $this->createBranchManager($company, $branch);

        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, $company, $branch);

        $this->actingAs($applicant)->post(route('listings.inquire', $listing), [
            'notes' => 'We have a fenced yard.',
        ])->assertRedirect();
        $case = AdoptionInquiry::query()->where('pet_listing_id', $listing->id)->firstOrFail();
        $applicantMsg = $case->applicantMessages()->firstOrFail();

        // Coordinator relays applicant info to owner channel -> sender is coordinator, linked via relayed_from_message_id
        $this->actingAs($manager)->post(route('admin.adoption-cases.relay', [$case, $applicantMsg]), [
            'body' => 'Applicant shared they have a fenced yard.',
        ])->assertRedirect();

        $relayed = $case->ownerMessages()->firstOrFail();
        $this->assertSame($manager->id, $relayed->sender_user_id);
        $this->assertSame('coordinator', $relayed->sender_role);
        $this->assertSame($applicantMsg->id, $relayed->relayed_from_message_id);

        // Internal note visible to coordinator/admin, forbidden to customers
        $this->actingAs($manager)->post(route('admin.adoption-cases.notes.store', $case), [
            'body' => 'Internal background check passed.',
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('admin.adoption-cases.notes.store', $case), ['body' => 'Hack'])->assertForbidden();
        $this->actingAs($applicant)->get(route('customer.adoption-inquiries.show', $case))
            ->assertDontSee('Internal background check passed.');

        // Coordinator progresses & recommends, cannot make final decision
        $this->actingAs($manager)->patch(route('admin.adoption-cases.progress', $case), ['status' => 'coordinating'])->assertRedirect();
        $this->actingAs($manager)->post(route('admin.adoption-cases.recommend', $case), [
            'recommended_outcome' => 'accept',
            'recommendation_note' => 'Both parties verified.',
        ])->assertRedirect();
        $this->assertSame(AdoptionInquiryStatus::Recommended, $case->refresh()->status);

        $this->actingAs($manager)->post(route('admin.adoption-cases.decide', $case), [
            'decision' => 'accepted',
        ])->assertForbidden();

        // Central Admin notified of recommendation
        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $centralAdmin->id,
            'type' => 'adoption_inquiry.recommended',
        ]);
    }

    public function test_multiple_applicants_and_single_accepted_outcome_closes_siblings(): void
    {
        $company = $this->resolveCompany();
        $branch = $this->createBranch($company, 'Branch Main', 'BR-1');
        $centralAdmin = $this->createCentralAdmin($company);
        $this->createBranchManager($company, $branch);

        $owner = User::factory()->create(['role' => 'customer']);
        $applicant1 = User::factory()->create(['role' => 'customer']);
        $applicant2 = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, $company, $branch);

        $this->actingAs($applicant1)->post(route('listings.inquire', $listing), ['notes' => 'Applicant 1'])->assertRedirect();
        $this->actingAs($applicant2)->post(route('listings.inquire', $listing), ['notes' => 'Applicant 2'])->assertRedirect();

        $case1 = AdoptionInquiry::query()->where('applicant_user_id', $applicant1->id)->firstOrFail();
        $case2 = AdoptionInquiry::query()->where('applicant_user_id', $applicant2->id)->firstOrFail();

        $this->actingAs($centralAdmin)->post(route('admin.adoption-cases.decide', $case1), [
            'decision' => 'accepted',
            'decision_note' => 'Approved by Central Admin.',
        ])->assertRedirect();

        $this->assertSame(AdoptionInquiryStatus::Accepted, $case1->refresh()->status);
        $this->assertSame(AdoptionInquiryStatus::Closed, $case2->refresh()->status);
        $this->assertSame(PetListingStatus::Completed, $listing->refresh()->status);

        // Concurrent/second acceptance attempt fails cleanly
        $this->expectException(ValidationException::class);
        app(AdoptionCaseService::class)->decideCase($case2, AdoptionInquiryStatus::Accepted, $centralAdmin);
    }

    public function test_customer_applicant_can_withdraw_and_owner_can_request_withdrawal(): void
    {
        $company = $this->resolveCompany();
        $branch = $this->createBranch($company, 'Branch Main', 'BR-1');
        $this->createCentralAdmin($company);
        $this->createBranchManager($company, $branch);

        $owner = User::factory()->create(['role' => 'customer']);
        $applicant = User::factory()->create(['role' => 'customer']);
        $listing = $this->createCustomerListing($owner, $company, $branch);

        $this->actingAs($applicant)->post(route('listings.inquire', $listing), ['notes' => 'Applying'])->assertRedirect();
        $case = AdoptionInquiry::query()->where('pet_listing_id', $listing->id)->firstOrFail();

        $this->actingAs($owner)->post(route('customer.adoption-inquiries.request-withdrawal', $case), [
            'reason' => 'Pet adopted locally.',
        ])->assertRedirect();
        $this->assertNotNull($case->refresh()->owner_withdrawal_requested_at);

        $this->actingAs($applicant)->patch(route('customer.adoption-inquiries.status.update', $case), [
            'status' => 'withdrawn',
        ])->assertRedirect();
        $this->assertSame(AdoptionInquiryStatus::Withdrawn, $case->refresh()->status);
    }

    private function resolveCompany(): Company
    {
        return Company::query()->withoutGlobalScopes()->first() ?? Company::forceCreate([
            'name' => 'PawHaven',
            'slug' => 'pawhaven',
            'is_active' => true,
        ]);
    }

    private function createBranch(Company $company, string $name, string $code): Branch
    {
        return Branch::forceCreate([
            'company_id' => $company->id,
            'name' => $name,
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function createCentralAdmin(Company $company): User
    {
        $existing = BusinessMembership::query()
            ->where('company_id', $company->id)
            ->where('role', BusinessAccessService::OWNER)
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->first();

        if ($existing !== null) {
            return User::query()->findOrFail($existing->user_id);
        }

        $admin = User::factory()->create(['role' => 'admin']);
        BusinessMembership::create([
            'user_id' => $admin->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);

        return $admin;
    }

    private function createBranchManager(Company $company, Branch $branch): User
    {
        $manager = User::factory()->create(['role' => 'staff']);
        BusinessMembership::create([
            'user_id' => $manager->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'role' => BusinessAccessService::MANAGER,
            'is_active' => true,
        ]);

        return $manager;
    }

    private function createCustomerListing(User $owner, Company $company, Branch $branch): PetListing
    {
        $category = PetCategory::factory()->create();
        $listing = PetListing::factory()
            ->for($owner, 'seller')
            ->for($category, 'petCategory')
            ->adoption()
            ->make(['status' => PetListingStatus::Published]);
        $listing->owner_role = 'customer';
        $listing->company_id = $company->id;
        $listing->branch_id = $branch->id;
        $listing->save();

        return $listing;
    }
}
