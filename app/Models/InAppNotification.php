<?php

namespace App\Models;

use App\Services\BusinessAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $recipient_user_id
 * @property int|null $company_id
 * @property int|null $branch_id
 * @property string $category
 * @property string $type
 * @property string $severity
 * @property string $title
 * @property string $body
 * @property string|null $action_url
 * @property array<string, mixed>|null $meta
 * @property string|null $dedupe_key
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $recipient
 * @property-read Company|null $company
 * @property-read Branch|null $branch
 */
class InAppNotification extends Model
{
    protected $table = 'in_app_notifications';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'recipient_user_id',
        'company_id',
        'branch_id',
        'category',
        'type',
        'severity',
        'title',
        'body',
        'action_url',
        'meta',
        'dedupe_key',
        'read_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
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
     * Scope notifications strictly to the authenticated recipient and revalidate active business/branch access.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user, ?BusinessAccessService $businessAccess = null): Builder
    {
        $access = $businessAccess ?? app(BusinessAccessService::class);
        $query->where('recipient_user_id', $user->getKey());

        if ($user->isAdmin()) {
            $memberships = $access->activeMemberships($user);
            $ownerMembership = $memberships->first(
                fn (BusinessMembership $membership): bool => $membership->role === BusinessAccessService::OWNER
                    && $membership->branch_id === null,
            );

            if ($ownerMembership !== null) {
                return $query->where(function (Builder $scope) use ($ownerMembership): void {
                    $scope->whereNull('company_id')
                        ->orWhere('company_id', $ownerMembership->company_id);
                });
            }

            // Secondary Platform Admin: platform-level notifications only (never Shop Owner business alerts).
            return $query->whereNull('company_id');
        }

        if ($user->isStaff()) {
            $membership = $access->activeMemberships($user)->first();
            if ($membership === null) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('company_id', $membership->company_id)
                ->where('branch_id', $membership->branch_id);
        }

        // Marketplace Sellers & Customers receive only non-business personal notifications.
        return $query->whereNull('company_id');
    }
}
