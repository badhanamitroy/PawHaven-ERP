<?php

namespace App\Models;

use App\Enums\ListingModerationActionType;
use App\Enums\PetListingStatus;
use App\Enums\PetListingType;
use Database\Factories\PetListingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Services\CompanyConfigService;
use App\Services\CurrencyPolicy;

/**
 * @property PetListingType $listing_type
 * @property int|null $price_minor
 * @property PetListingStatus $status
 */
#[Fillable(['seller_id', 'pet_category_id', 'breed_id', 'title', 'description', 'listing_type', 'price_minor', 'location', 'status'])]
class PetListing extends Model
{
    /** @use HasFactory<PetListingFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (PetListing $listing): void {
            $policy = app(CurrencyPolicy::class);
            $currency = $policy->current();
            $policy->assertCanCreateIn($currency);
            $listing->setAttribute('currency', $currency);

            if ($listing->getAttribute('owner_role') === null) {
                $listing->setAttribute('owner_role', 'seller');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'listing_type' => PetListingType::class,
            'status' => PetListingStatus::class,
            'price_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<PetCategory, $this>
     */
    public function petCategory(): BelongsTo
    {
        return $this->belongsTo(PetCategory::class);
    }

    /**
     * @return BelongsTo<Breed, $this>
     */
    public function breed(): BelongsTo
    {
        return $this->belongsTo(Breed::class);
    }

    /**
     * @return HasMany<ListingImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('position');
    }

    /**
     * @return HasMany<ListingModerationAction, $this>
     */
    public function moderationActions(): HasMany
    {
        return $this->hasMany(ListingModerationAction::class)->latest();
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'pet_listing_id');
    }

    /**
     * @return HasMany<AdoptionInquiry, $this>
     */
    public function adoptionInquiries(): HasMany
    {
        return $this->hasMany(AdoptionInquiry::class, 'pet_listing_id');
    }

    public function isCustomerOwned(): bool
    {
        return $this->owner_role === 'customer';
    }

    public function isSellerOwned(): bool
    {
        return $this->owner_role !== 'customer';
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCustomerOwned(Builder $query): Builder
    {
        return $query->where('owner_role', 'customer');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSellerOwned(Builder $query): Builder
    {
        return $query->where('owner_role', 'seller');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function savedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_pets')->withTimestamps();
    }

    public function submitForReview(User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $this);

        if ($this->isSellerOwned() && ! (bool) app(CompanyConfigService::class)->get('features.marketplace_seller_enabled', true)) {
            throw ValidationException::withMessages([
                'status' => __('Marketplace Seller submissions are currently disabled by the Shop Owner.'),
            ]);
        }

        if (! in_array($this->status, [PetListingStatus::Draft, PetListingStatus::Rejected], true)) {
            throw ValidationException::withMessages([
                'status' => __('Only draft or rejected listings can be submitted for review.'),
            ]);
        }

        $this->status = PetListingStatus::PendingReview;
        $this->save();
    }

    public function pause(User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $this);

        if ($this->status !== PetListingStatus::Published) {
            throw ValidationException::withMessages([
                'status' => __('Only published listings can be paused.'),
            ]);
        }

        $this->status = PetListingStatus::Paused;
        $this->save();
    }

    public function resume(User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $this);

        if ($this->isSellerOwned() && ! (bool) app(CompanyConfigService::class)->get('features.marketplace_seller_enabled', true)) {
            throw ValidationException::withMessages([
                'status' => __('Marketplace Seller operations are currently disabled by the Shop Owner.'),
            ]);
        }

        if ($this->status !== PetListingStatus::Paused) {
            throw ValidationException::withMessages([
                'status' => __('Only paused listings can be resumed.'),
            ]);
        }

        $this->status = PetListingStatus::Published;
        $this->save();
    }

    public function markCompleted(User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $this);

        if (! in_array($this->status, [PetListingStatus::Published, PetListingStatus::Paused], true)) {
            throw ValidationException::withMessages([
                'status' => __('Only published or paused listings can be marked as completed.'),
            ]);
        }

        $this->status = PetListingStatus::Completed;
        $this->save();
    }

    public function moderate(
        User $admin,
        ListingModerationActionType $action,
        ?string $note = null,
    ): ListingModerationAction {
        Gate::forUser($admin)->authorize('moderate', $this);

        $nextStatus = match ($action) {
            ListingModerationActionType::Approved => $this->moderationStatus(PetListingStatus::Published),
            ListingModerationActionType::Rejected => $this->moderationStatus(PetListingStatus::Rejected),
            ListingModerationActionType::Removed => $this->moderationStatus(PetListingStatus::Removed),
        };

        return DB::transaction(function () use ($admin, $action, $note, $nextStatus): ListingModerationAction {
            $this->status = $nextStatus;
            $this->save();

            return $this->moderationActions()->create([
                'admin_user_id' => $admin->id,
                'action' => $action,
                'note' => $note,
            ]);
        });
    }

    private function moderationStatus(PetListingStatus $nextStatus): PetListingStatus
    {
        $allowed = match ($nextStatus) {
            PetListingStatus::Published, PetListingStatus::Rejected => [PetListingStatus::PendingReview],
            PetListingStatus::Removed => [
                PetListingStatus::Draft,
                PetListingStatus::PendingReview,
                PetListingStatus::Published,
                PetListingStatus::Rejected,
                PetListingStatus::Paused,
            ],
            default => [],
        };

        if (! in_array($this->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => __('This moderation action is not available for the listing status.'),
            ]);
        }

        return $nextStatus;
    }
}
