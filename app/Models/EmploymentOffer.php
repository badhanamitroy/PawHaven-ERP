<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $job_application_id
 * @property int $company_id
 * @property int $branch_id
 * @property int|null $offered_by_user_id
 * @property int|null $employee_user_id
 * @property int|null $active_application_id
 * @property string $position_type
 * @property string $candidate_email
 * @property string $employment_terms
 * @property string|null $compensation
 * @property CarbonImmutable|null $acceptance_deadline
 * @property string $status
 * @property string $token_hash
 * @property int $resend_count
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read JobApplication $application
 * @property-read Company $company
 * @property-read Branch $branch
 * @property-read User|null $offeredBy
 * @property-read User|null $employee
 * @property-read Collection<int, EmploymentOfferOtpChallenge> $otpChallenges
 */
class EmploymentOffer extends Model
{
    protected $fillable = [
        'job_application_id', 'company_id', 'branch_id', 'offered_by_user_id', 'employee_user_id',
        'active_application_id', 'position_type', 'candidate_email', 'employment_terms', 'compensation',
        'acceptance_deadline', 'status', 'token_hash', 'resend_count', 'issued_at',
        'accepted_at', 'revoked_at',
    ];

    protected $hidden = ['token_hash', 'active_application_id', 'candidate_email'];

    protected function casts(): array
    {
        return [
            'resend_count' => 'integer',
            'acceptance_deadline' => 'datetime',
            'issued_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JobApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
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
    public function offeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_user_id');
    }

    /**
     * @return HasMany<EmploymentOfferOtpChallenge, $this>
     */
    public function otpChallenges(): HasMany
    {
        return $this->hasMany(EmploymentOfferOtpChallenge::class, 'offer_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'offered'
            && $this->revoked_at === null
            && $this->acceptance_deadline !== null
            && $this->acceptance_deadline->isFuture();
    }
}
