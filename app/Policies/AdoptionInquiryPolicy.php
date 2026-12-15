<?php

namespace App\Policies;

use App\Enums\AdoptionInquiryStatus;
use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\BusinessMembership;
use App\Models\User;
use App\Services\BusinessAccessService;

class AdoptionInquiryPolicy
{
    public function isCentralAdmin(User $user): bool
    {
        return ! $user->isSuspended()
            && app(BusinessAccessService::class)->isShopOwner($user);
    }

    public function isAssignedBranchManager(User $user, AdoptionInquiry $inquiry): bool
    {
        if (! $user->isStaff() || $user->isSuspended() || $inquiry->branch_id === null) {
            return false;
        }

        return app(BusinessAccessService::class)->activeMemberships($user)->contains(
            fn (BusinessMembership $membership): bool => $membership->role === BusinessAccessService::MANAGER
                && $membership->branch_id === $inquiry->branch_id
        );
    }

    public function view(User $user, AdoptionInquiry $inquiry): bool
    {
        return $this->isCentralAdmin($user)
            || $this->isAssignedBranchManager($user, $inquiry)
            || $inquiry->isParticipant($user);
    }

    public function viewChannel(User $user, AdoptionInquiry $inquiry, string $channel): bool
    {
        if ($this->isCentralAdmin($user) || $this->isAssignedBranchManager($user, $inquiry)) {
            return in_array($channel, [
                AdoptionInquiryMessage::CHANNEL_OWNER,
                AdoptionInquiryMessage::CHANNEL_APPLICANT,
                AdoptionInquiryMessage::CHANNEL_LEGACY,
            ], true);
        }

        if ($channel === AdoptionInquiryMessage::CHANNEL_OWNER) {
            return $inquiry->isOwnedBy($user);
        }

        if ($channel === AdoptionInquiryMessage::CHANNEL_APPLICANT) {
            return (int) $inquiry->applicant_user_id === (int) $user->id;
        }

        return false;
    }

    public function reply(User $user, AdoptionInquiry $inquiry): bool
    {
        if ($user->isSuspended() || ! $inquiry->status->canReply()) {
            return false;
        }

        return $this->isCentralAdmin($user)
            || $this->isAssignedBranchManager($user, $inquiry)
            || $inquiry->isParticipant($user);
    }

    public function replyChannel(User $user, AdoptionInquiry $inquiry, string $channel): bool
    {
        if ($user->isSuspended() || ! $inquiry->status->canReply()) {
            return false;
        }

        if (! in_array($channel, [AdoptionInquiryMessage::CHANNEL_OWNER, AdoptionInquiryMessage::CHANNEL_APPLICANT], true)) {
            return false;
        }

        if ($this->isCentralAdmin($user) || $this->isAssignedBranchManager($user, $inquiry)) {
            return true;
        }

        if ($channel === AdoptionInquiryMessage::CHANNEL_OWNER) {
            return $inquiry->isOwnedBy($user);
        }

        return (int) $inquiry->applicant_user_id === (int) $user->id;
    }

    public function viewInternalNotes(User $user, AdoptionInquiry $inquiry): bool
    {
        return $this->isCentralAdmin($user) || $this->isAssignedBranchManager($user, $inquiry);
    }

    public function addInternalNote(User $user, AdoptionInquiry $inquiry): bool
    {
        return ! $user->isSuspended() && $this->viewInternalNotes($user, $inquiry);
    }

    public function coordinate(User $user, AdoptionInquiry $inquiry): bool
    {
        return ! $user->isSuspended() && ($this->isCentralAdmin($user) || $this->isAssignedBranchManager($user, $inquiry));
    }

    public function recommend(User $user, AdoptionInquiry $inquiry): bool
    {
        return $this->coordinate($user, $inquiry);
    }

    public function assignCoordinator(User $user, AdoptionInquiry $inquiry): bool
    {
        return $this->isCentralAdmin($user);
    }

    public function decide(User $user, AdoptionInquiry $inquiry): bool
    {
        return $this->isCentralAdmin($user);
    }

    public function requestOwnerWithdrawal(User $user, AdoptionInquiry $inquiry): bool
    {
        return ! $user->isSuspended()
            && $inquiry->isOwnedBy($user)
            && ! $inquiry->status->isTerminal();
    }

    public function updateStatus(User $user, AdoptionInquiry $inquiry, ?AdoptionInquiryStatus $nextStatus = null): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        if ($nextStatus === null) {
            return ! $inquiry->status->isTerminal() && $this->view($user, $inquiry);
        }

        if (! $inquiry->status->canTransitionTo($nextStatus)) {
            return false;
        }

        if ($this->isCentralAdmin($user)) {
            return in_array($nextStatus, [
                AdoptionInquiryStatus::Reviewing,
                AdoptionInquiryStatus::Coordinating,
                AdoptionInquiryStatus::Recommended,
                AdoptionInquiryStatus::Accepted,
                AdoptionInquiryStatus::Declined,
                AdoptionInquiryStatus::Closed,
            ], true);
        }

        if ($this->isAssignedBranchManager($user, $inquiry)) {
            return in_array($nextStatus, [
                AdoptionInquiryStatus::Reviewing,
                AdoptionInquiryStatus::Coordinating,
                AdoptionInquiryStatus::Recommended,
            ], true);
        }

        if ((int) $inquiry->applicant_user_id === (int) $user->id) {
            return $nextStatus === AdoptionInquiryStatus::Withdrawn;
        }

        return false;
    }
}
