<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $offer_id
 * @property int|null $active_offer_id
 * @property string $email
 * @property string $otp_hash
 * @property int $attempts
 * @property int $max_attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $invalidated_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EmploymentOffer $offer
 */
class EmploymentOfferOtpChallenge extends Model
{
    protected $fillable = [
        'offer_id', 'active_offer_id', 'email', 'otp_hash', 'attempts', 'max_attempts',
        'expires_at', 'last_sent_at', 'verified_at', 'consumed_at', 'invalidated_at',
    ];

    protected $hidden = ['otp_hash', 'active_offer_id', 'email'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'verified_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EmploymentOffer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(EmploymentOffer::class, 'offer_id');
    }
}
