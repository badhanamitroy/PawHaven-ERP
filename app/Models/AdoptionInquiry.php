<?php

namespace App\Models;

use App\Enums\AdoptionInquiryStatus;
use App\Enums\PetListingType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property AdoptionInquiryStatus $status
 * @property CarbonImmutable|null $last_message_at
 */
#[Fillable(['applicant_phone', 'applicant_city', 'applicant_address'])]
class AdoptionInquiry extends Model
{
    protected static function booted(): void
    {
        static::creating(function (AdoptionInquiry $inquiry): void {
            if (empty($inquiry->inquiry_number)) {
                $inquiry->inquiry_number = 'ADQ-'.strtoupper(Str::random(8));
            }

            if ($inquiry->getAttribute('status') === null) {
                $inquiry->status = AdoptionInquiryStatus::Pending;
            }

            $listing = $inquiry->petListing()->first();
            if ($listing !== null) {
                if ($listing->listing_type === PetListingType::Sale) {
                    throw ValidationException::withMessages([
                        'pet_listing_id' => 'Commercial sale listings cannot use adoption inquiries.',
                    ]);
                }

                if ((int) $listing->seller_id === (int) $inquiry->applicant_user_id) {
                    throw ValidationException::withMessages([
                        'applicant_user_id' => 'You cannot submit an adoption inquiry for your own listing.',
                    ]);
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => AdoptionInquiryStatus::class,
            'last_message_at' => 'immutable_datetime',
            'recommended_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'owner_withdrawal_requested_at' => 'immutable_datetime',
        ];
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
     * @return BelongsTo<User, $this>
     */
    public function assignedCoordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_coordinator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recommendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<PetListing, $this>
     */
    public function petListing(): BelongsTo
    {
        return $this->belongsTo(PetListing::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    /**
     * @return HasMany<AdoptionInquiryMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AdoptionInquiryMessage::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<AdoptionInquiryMessage, $this>
     */
    public function ownerMessages(): HasMany
    {
        return $this->messages()->where('channel', AdoptionInquiryMessage::CHANNEL_OWNER);
    }

    /**
     * @return HasMany<AdoptionInquiryMessage, $this>
     */
    public function applicantMessages(): HasMany
    {
        return $this->messages()->where('channel', AdoptionInquiryMessage::CHANNEL_APPLICANT);
    }

    /**
     * @return HasMany<AdoptionCaseAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(AdoptionCaseAssignment::class)->latest('created_at')->latest('id');
    }

    /**
     * @return HasMany<AdoptionCaseNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(AdoptionCaseNote::class)->latest('created_at')->latest('id');
    }

    public function owner(): ?User
    {
        return $this->petListing?->seller;
    }

    public function isOwnedBy(User $user): bool
    {
        $ownerId = $this->petListing?->seller_id;

        return $ownerId !== null && (int) $ownerId === (int) $user->id;
    }

    public function isParticipant(User $user): bool
    {
        return (int) $this->applicant_user_id === (int) $user->id || $this->isOwnedBy($user);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForOwner(Builder $query, User $owner): Builder
    {
        return $query->whereHas('petListing', fn (Builder $listingQuery) => $listingQuery->where('seller_id', $owner->id));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForApplicant(Builder $query, User $applicant): Builder
    {
        return $query->where('applicant_user_id', $applicant->id);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForParticipant(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('applicant_user_id', $user->id)
                ->orWhereHas('petListing', fn (Builder $listingQuery) => $listingQuery->where('seller_id', $user->id));
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            AdoptionInquiryStatus::Pending->value,
            AdoptionInquiryStatus::Reviewing->value,
            AdoptionInquiryStatus::Coordinating->value,
            AdoptionInquiryStatus::Recommended->value,
        ]);
    }

    public function addMessage(User $sender, string $body): AdoptionInquiryMessage
    {
        if ($this->isOwnedBy($sender)) {
            return $this->addChannelMessage($sender, AdoptionInquiryMessage::CHANNEL_OWNER, $body, 'owner');
        }

        if ((int) $this->applicant_user_id === (int) $sender->id) {
            return $this->addChannelMessage($sender, AdoptionInquiryMessage::CHANNEL_APPLICANT, $body, 'applicant');
        }

        Gate::forUser($sender)->authorize('reply', $this);

        throw ValidationException::withMessages([
            'channel' => 'Coordinator replies must specify a target channel.',
        ]);
    }

    /**
     * @param  int<0, max>|null  $relayedFromMessageId
     */
    public function addChannelMessage(
        User $sender,
        string $channel,
        string $body,
        string $senderRole,
        ?int $relayedFromMessageId = null,
    ): AdoptionInquiryMessage {
        Gate::forUser($sender)->authorize('replyChannel', [$this, $channel]);

        $trimmed = trim($body);
        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'body' => 'Message body cannot be empty.',
            ]);
        }

        return DB::transaction(function () use ($sender, $channel, $trimmed, $senderRole, $relayedFromMessageId): AdoptionInquiryMessage {
            $locked = self::query()->with('petListing')->lockForUpdate()->findOrFail($this->id);

            if (! $locked->status->canReply()) {
                throw ValidationException::withMessages([
                    'body' => 'This adoption case is terminal and no longer accepts messages.',
                ]);
            }

            $message = new AdoptionInquiryMessage(['body' => $trimmed]);
            $message->adoption_inquiry_id = $locked->id;
            $message->setAttribute('sender_user_id', $sender->id);
            $message->channel = $channel;
            $message->sender_role = $senderRole;
            $message->relayed_from_message_id = $relayedFromMessageId;
            $message->save();

            $locked->last_message_at = now()->toImmutable();
            $locked->save();

            $this->refresh();

            return $message;
        });
    }

    public function transitionStatus(User $actor, AdoptionInquiryStatus $nextStatus): void
    {
        DB::transaction(function () use ($actor, $nextStatus): void {
            $locked = self::query()->with('petListing')->lockForUpdate()->findOrFail($this->id);
            Gate::forUser($actor)->authorize('updateStatus', [$locked, $nextStatus]);

            if (! $locked->status->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition adoption inquiry from {$locked->status->value} to {$nextStatus->value}.",
                ]);
            }

            $locked->status = $nextStatus;
            $locked->save();
            $this->refresh();
        });
    }
}
