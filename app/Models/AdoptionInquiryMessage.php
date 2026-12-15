<?php

namespace App\Models;

use App\Services\BusinessAccessService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['body'])]
class AdoptionInquiryMessage extends Model
{
    public const CHANNEL_OWNER = 'owner';

    public const CHANNEL_APPLICANT = 'applicant';

    public const CHANNEL_LEGACY = 'legacy';

    protected static function booted(): void
    {
        static::creating(function (AdoptionInquiryMessage $message): void {
            $inquiry = $message->inquiry()->with('petListing')->first();
            $sender = User::query()->find($message->sender_user_id);

            if ($inquiry === null || $sender === null) {
                throw ValidationException::withMessages([
                    'sender_user_id' => 'Invalid inquiry or sender.',
                ]);
            }

            $channel = (string) ($message->channel ?: '');
            if (! in_array($channel, [self::CHANNEL_OWNER, self::CHANNEL_APPLICANT], true)) {
                throw ValidationException::withMessages([
                    'channel' => 'Messages must target either the owner or applicant coordinator channel.',
                ]);
            }

            if (! $inquiry->status->canReply()) {
                throw ValidationException::withMessages([
                    'adoption_inquiry_id' => 'Cannot post messages to a terminal adoption case.',
                ]);
            }

            $access = app(BusinessAccessService::class);
            $isCentralAdmin = $access->isShopOwner($sender);
            $isAssignedManager = $sender->isStaff()
                && ! $sender->isSuspended()
                && $inquiry->branch_id !== null
                && $access->activeMemberships($sender)->contains(
                    fn (BusinessMembership $m): bool => $m->role === BusinessAccessService::MANAGER
                        && $m->branch_id === $inquiry->branch_id
                );

            $isOwnerOnOwnerChannel = $channel === self::CHANNEL_OWNER && $inquiry->isOwnedBy($sender);
            $isApplicantOnApplicantChannel = $channel === self::CHANNEL_APPLICANT
                && (int) $inquiry->applicant_user_id === (int) $sender->id;

            if (! ($isCentralAdmin || $isAssignedManager || $isOwnerOnOwnerChannel || $isApplicantOnApplicantChannel)) {
                throw ValidationException::withMessages([
                    'sender_user_id' => 'You are not authorized to post on this adoption communication channel.',
                ]);
            }
        });
    }

    /**
     * @return BelongsTo<AdoptionInquiry, $this>
     */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(AdoptionInquiry::class, 'adoption_inquiry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function relayedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'relayed_from_message_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForOwnerChannel(Builder $query): Builder
    {
        return $query->where('channel', self::CHANNEL_OWNER);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForApplicantChannel(Builder $query): Builder
    {
        return $query->where('channel', self::CHANNEL_APPLICANT);
    }
}
