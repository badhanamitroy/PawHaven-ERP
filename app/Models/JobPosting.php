<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $created_by_user_id
 * @property string $title
 * @property string $slug
 * @property string $position_type
 * @property string $summary
 * @property string $description
 * @property string|null $responsibilities
 * @property string|null $requirements
 * @property string|null $employment_type
 * @property int $openings
 * @property CarbonImmutable|null $application_deadline
 * @property string $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company $company
 * @property-read Collection<int, Branch> $branches
 * @property-read Collection<int, JobApplication> $applications
 */
class JobPosting extends Model
{
    public const POSITIONS = ['seller', 'manager'];

    public const STATUSES = ['draft', 'published', 'closed', 'archived'];

    protected $fillable = [
        'company_id', 'created_by_user_id', 'title', 'slug', 'position_type', 'summary',
        'description', 'responsibilities', 'requirements', 'employment_type', 'openings',
        'application_deadline', 'status', 'published_at', 'closed_at', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'openings' => 'integer',
            'application_deadline' => 'date',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyOpen(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $query) => $query->whereNull('application_deadline')
                ->orWhereDate('application_deadline', '>=', today()));
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'job_posting_branches')
            ->withPivot('company_id')->withTimestamps();
    }

    /**
     * @return HasMany<JobApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function isAcceptingApplications(): bool
    {
        return $this->status === 'published'
            && ($this->application_deadline === null || $this->application_deadline->isToday() || $this->application_deadline->isFuture());
    }
}
