<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $job_posting_id
 * @property int|null $preferred_branch_id
 * @property string $full_name
 * @property string $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $experience
 * @property string|null $motivation
 * @property string|null $cv_path
 * @property string $status
 * @property string|null $internal_notes
 * @property string|null $active_submission_key
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read JobPosting $posting
 * @property-read Branch|null $preferredBranch
 * @property-read Collection<int, EmploymentOffer> $offers
 */
class JobApplication extends Model
{
    public const STATUSES = [
        'submitted', 'shortlisted', 'selected', 'offered', 'awaiting_owner_approval',
        'hired', 'rejected', 'withdrawn',
    ];

    protected $fillable = [
        'job_posting_id', 'preferred_branch_id', 'full_name', 'email', 'phone', 'address',
        'experience', 'motivation', 'cv_path', 'status', 'internal_notes',
        'active_submission_key', 'submitted_at', 'reviewed_at',
    ];

    protected $hidden = [
        'email', 'phone', 'address', 'experience', 'motivation', 'internal_notes',
        'cv_path', 'active_submission_key',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JobPosting, $this>
     */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function preferredBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'preferred_branch_id');
    }

    /**
     * @return HasMany<EmploymentOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(EmploymentOffer::class, 'job_application_id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['hired', 'rejected', 'withdrawn'], true);
    }
}
