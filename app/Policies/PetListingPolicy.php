<?php

namespace App\Policies;

use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use App\Models\PetListing;
use App\Models\User;
use App\Services\CompanyConfigService;

class PetListingPolicy
{
    public function view(?User $user, PetListing $petListing): bool
    {
        if ($petListing->status === PetListingStatus::Published && ! ($petListing->seller?->isSuspended() ?? false)) {
            return true;
        }

        if (! $user instanceof User) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ((int) $petListing->seller_id !== (int) $user->id) {
            return false;
        }

        return ($user->isSeller() && $petListing->isSellerOwned())
            || ($user->isCustomer() && $petListing->isCustomerOwned());
    }

    public function create(User $user, ?PetListingType $listingType = null): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        if ($user->isSeller()) {
            return (bool) app(CompanyConfigService::class)->get('features.marketplace_seller_enabled', true);
        }

        if ($user->isCustomer()) {
            return $listingType !== PetListingType::Sale;
        }

        return false;
    }

    public function update(User $user, PetListing $petListing): bool
    {
        if ($user->isSuspended() || (int) $petListing->seller_id !== (int) $user->id) {
            return false;
        }

        if ($user->isSeller()) {
            return $petListing->isSellerOwned();
        }

        if ($user->isCustomer()) {
            return $petListing->isCustomerOwned()
                && $petListing->listing_type !== PetListingType::Sale;
        }

        return false;
    }

    public function delete(User $user, PetListing $petListing): bool
    {
        return $this->update($user, $petListing);
    }

    public function moderate(User $user, PetListing $petListing): bool
    {
        return $user->isAdmin();
    }
}
