<?php

namespace App\Services;

use App\Enums\AdoptionInquiryStatus;
use App\Enums\PetListingStatus;
use App\Models\AdoptionCaseAssignment;
use App\Models\AdoptionInquiry;
use App\Models\BusinessMembership;
use App\Models\PetListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AdoptionCaseService
{
    public function __construct(
        private readonly BusinessAccessService $businessAccess,
        private readonly InAppNotificationService $notifications,
    ) {}

    public function resolveDefaultCoordinator(?int $companyId, ?int $branchId): ?User
    {
        if ($companyId === null || $branchId === null) {
            return null;
        }

        $membership = BusinessMembership::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->where('role', BusinessAccessService::MANAGER)
            ->where('is_active', true)
            ->whereHas('company', fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true))
            ->whereHas('branch', fn (Builder $q) => $q->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('is_active', true))
            ->whereHas('user', function (Builder $q): void {
                $q->where('role', 'staff');
                if (Schema::hasColumn('users', 'suspended_at')) {
                    $q->whereNull('suspended_at');
                }
            })
            ->with('user')
            ->orderBy('id')
            ->first();

        return $membership?->user;
    }

    /**
     * @return Collection<int, User>
     */
    public function eligibleCoordinators(?int $companyId = null, ?int $branchId = null): Collection
    {
        return BusinessMembership::query()
            ->when($companyId !== null, fn (Builder $q) => $q->where('company_id', $companyId))
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('role', BusinessAccessService::MANAGER)
            ->where('is_active', true)
            ->whereNotNull('branch_id')
            ->whereHas('company', fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true))
            ->whereHas('branch', fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true))
            ->whereHas('user', function (Builder $q): void {
                $q->where('role', 'staff');
                if (Schema::hasColumn('users', 'suspended_at')) {
                    $q->whereNull('suspended_at');
                }
            })
            ->with('user')
            ->get()
            ->map(fn (BusinessMembership $m): User => $m->user)
            ->unique('id')
            ->values();
    }

    public function assignInitialCoordinator(AdoptionInquiry $inquiry): void
    {
        $coordinator = $this->resolveDefaultCoordinator($inquiry->company_id, $inquiry->branch_id);

        if ($coordinator === null) {
            $this->notifications->notifyAdoptionCaseUnassigned($inquiry);

            return;
        }

        DB::transaction(function () use ($inquiry, $coordinator): void {
            $locked = AdoptionInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            $locked->assigned_coordinator_id = $coordinator->id;
            $locked->save();

            $assignment = new AdoptionCaseAssignment(['reason' => 'Automatic default assignment by listing branch.']);
            $assignment->adoption_inquiry_id = $locked->id;
            $assignment->previous_coordinator_id = null;
            $assignment->new_coordinator_id = $coordinator->id;
            $assignment->assigned_by_user_id = null;
            $assignment->save();
        });

        $inquiry->refresh();
    }

    public function reassignCoordinator(
        AdoptionInquiry $inquiry,
        ?User $newCoordinator,
        User $actor,
        ?string $reason = null,
    ): AdoptionCaseAssignment {
        Gate::forUser($actor)->authorize('assignCoordinator', $inquiry);

        if ($newCoordinator !== null) {
            if ($newCoordinator->isSuspended() || ! $newCoordinator->isStaff()) {
                throw ValidationException::withMessages([
                    'coordinator_id' => 'Selected coordinator must be an active, non-suspended staff member.',
                ]);
            }

            $eligible = $this->businessAccess->activeMemberships($newCoordinator)->contains(
                fn (BusinessMembership $m): bool => $m->role === BusinessAccessService::MANAGER
                    && ($inquiry->branch_id === null || $m->branch_id === $inquiry->branch_id)
            );

            if (! $eligible) {
                throw ValidationException::withMessages([
                    'coordinator_id' => 'Selected user does not hold an active Branch Manager membership for this case branch.',
                ]);
            }
        }

        $assignment = DB::transaction(function () use ($inquiry, $newCoordinator, $actor, $reason): AdoptionCaseAssignment {
            $locked = AdoptionInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            $previousId = $locked->assigned_coordinator_id;

            $locked->assigned_coordinator_id = $newCoordinator?->id;
            if ($newCoordinator !== null && $locked->branch_id === null) {
                $membership = $this->businessAccess->activeMemberships($newCoordinator)->first();
                if ($membership !== null) {
                    $locked->branch_id = $membership->branch_id;
                    $locked->company_id = $membership->company_id;
                }
            }
            $locked->save();

            $record = new AdoptionCaseAssignment(['reason' => $reason ? trim($reason) : null]);
            $record->adoption_inquiry_id = $locked->id;
            $record->previous_coordinator_id = $previousId;
            $record->new_coordinator_id = $newCoordinator?->id;
            $record->assigned_by_user_id = $actor->id;
            $record->save();

            $inquiry->refresh();

            return $record;
        });

        $this->notifications->notifyAdoptionCaseReassigned($inquiry, $newCoordinator);

        return $assignment;
    }

    public function updateCoordinationProgress(
        AdoptionInquiry $inquiry,
        AdoptionInquiryStatus $nextStatus,
        User $actor,
    ): void {
        if (! in_array($nextStatus, [AdoptionInquiryStatus::Reviewing, AdoptionInquiryStatus::Coordinating], true)) {
            throw ValidationException::withMessages([
                'status' => 'Coordinators may only transition active cases to Reviewing or Coordinating.',
            ]);
        }

        DB::transaction(function () use ($inquiry, $nextStatus, $actor): void {
            $locked = AdoptionInquiry::query()->with('petListing')->lockForUpdate()->findOrFail($inquiry->id);
            Gate::forUser($actor)->authorize('coordinate', $locked);

            if (! $locked->status->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition case from {$locked->status->value} to {$nextStatus->value}.",
                ]);
            }

            $locked->status = $nextStatus;
            $locked->save();
            $inquiry->refresh();
        });
    }

    public function recordRecommendation(
        AdoptionInquiry $inquiry,
        string $outcome,
        string $note,
        User $actor,
    ): void {
        if (! in_array($outcome, ['accept', 'decline'], true)) {
            throw ValidationException::withMessages([
                'recommended_outcome' => 'Recommendation outcome must be accept or decline.',
            ]);
        }

        DB::transaction(function () use ($inquiry, $outcome, $note, $actor): void {
            $locked = AdoptionInquiry::query()->with('petListing')->lockForUpdate()->findOrFail($inquiry->id);
            Gate::forUser($actor)->authorize('recommend', $locked);

            if (! $locked->status->canTransitionTo(AdoptionInquiryStatus::Recommended)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot record a recommendation when case status is {$locked->status->value}.",
                ]);
            }

            $locked->status = AdoptionInquiryStatus::Recommended;
            $locked->recommended_outcome = $outcome;
            $locked->recommendation_note = trim($note);
            $locked->recommended_by_id = $actor->id;
            $locked->recommended_at = now()->toImmutable();
            $locked->save();
            $inquiry->refresh();
        });

        $this->notifications->notifyAdoptionCaseRecommended($inquiry, $actor);
    }

    public function decideCase(
        AdoptionInquiry $inquiry,
        AdoptionInquiryStatus $decision,
        User $actor,
        ?string $note = null,
    ): void {
        if (! in_array($decision, [AdoptionInquiryStatus::Accepted, AdoptionInquiryStatus::Declined, AdoptionInquiryStatus::Closed], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Central Admin final decision must be accepted, declined, or closed.',
            ]);
        }

        $closedSiblingIds = [];

        DB::transaction(function () use ($inquiry, $decision, $actor, $note, &$closedSiblingIds): void {
            $locked = AdoptionInquiry::query()->with('petListing')->lockForUpdate()->findOrFail($inquiry->id);
            Gate::forUser($actor)->authorize('decide', $locked);

            if (! $locked->status->canTransitionTo($decision)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition case from {$locked->status->value} to {$decision->value}.",
                ]);
            }

            if ($decision === AdoptionInquiryStatus::Accepted) {
                $listing = PetListing::query()->lockForUpdate()->findOrFail($locked->pet_listing_id);

                $alreadyAccepted = AdoptionInquiry::query()
                    ->where('pet_listing_id', $listing->id)
                    ->where('status', AdoptionInquiryStatus::Accepted->value)
                    ->where('id', '!=', $locked->id)
                    ->exists();

                if ($alreadyAccepted) {
                    throw ValidationException::withMessages([
                        'status' => 'Another adoption application has already been accepted for this listing.',
                    ]);
                }

                $listing->status = PetListingStatus::Completed;
                $listing->save();

                $siblings = AdoptionInquiry::query()
                    ->where('pet_listing_id', $listing->id)
                    ->where('id', '!=', $locked->id)
                    ->active()
                    ->lockForUpdate()
                    ->get();

                foreach ($siblings as $sibling) {
                    $sibling->status = AdoptionInquiryStatus::Closed;
                    $sibling->decided_by_id = $actor->id;
                    $sibling->decided_at = now()->toImmutable();
                    $sibling->decision_note = 'Closed automatically because another application for this listing was accepted.';
                    $sibling->save();
                    $closedSiblingIds[] = $sibling->id;
                }
            }

            $locked->status = $decision;
            $locked->decided_by_id = $actor->id;
            $locked->decided_at = now()->toImmutable();
            $locked->decision_note = $note ? trim($note) : null;
            $locked->save();

            $inquiry->refresh();
        });

        $this->notifications->notifyAdoptionCaseDecision($inquiry);

        if ($closedSiblingIds !== []) {
            $closedSiblings = AdoptionInquiry::query()->whereIn('id', $closedSiblingIds)->get();
            foreach ($closedSiblings as $sibling) {
                $this->notifications->notifyAdoptionCaseDecision($sibling);
            }
        }
    }
}
