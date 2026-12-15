<?php

namespace App\Models;

use App\Services\BusinessAccessService;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int<0, max> $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $city
 * @property string|null $bio
 * @property string|null $avatar_path
 * @property string|null $appearance_preference
 * @property array<string, bool>|null $notification_preferences
 * @property string|null $role
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone', 'city', 'bio'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * @var array<string, bool>
     */
    public const DEFAULT_NOTIFICATION_PREFERENCES = [
        'order_updates' => true,
        'adoption_alerts' => true,
        'saved_pet_updates' => false,
        'tips_and_offers' => false,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if ($user->role !== null && ! in_array($user->role, ['admin', 'staff', 'seller', 'customer', 'user', ''], true)) {
                throw ValidationException::withMessages(['role' => 'Select a supported account role.']);
            }

            if ($user->exists && $user->isDirty('role') && Schema::hasTable('business_memberships')) {
                $originalRole = $user->getOriginal('role');

                if ($originalRole === 'admin' && ! $user->isAdmin()
                    && $user->businessMemberships()->where('is_active', true)->where('role', 'owner')->exists()) {
                    throw ValidationException::withMessages([
                        'role' => 'The primary Shop Owner cannot leave the administrator role without an approved ownership transfer.',
                    ]);
                }

                if ($originalRole === 'staff' && ! $user->isStaff()
                    && $user->businessMemberships()->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages([
                        'role' => 'Staff members with active branch memberships cannot change identity role.',
                    ]);
                }
            }
        });

        static::updated(function (self $user): void {
            if ($user->wasChanged('password')) {
                $user->deviceSessions()
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
            'notification_preferences' => 'array',
        ];
    }

    public function resolvedAppearancePreference(): string
    {
        return in_array($this->appearance_preference, ['light', 'dark', 'system'], true)
            ? (string) $this->appearance_preference
            : 'light';
    }

    /**
     * @return array<string, bool>
     */
    public function resolvedNotificationPreferences(): array
    {
        $stored = is_array($this->notification_preferences) ? $this->notification_preferences : [];
        $resolved = [];

        foreach (self::DEFAULT_NOTIFICATION_PREFERENCES as $key => $default) {
            $resolved[$key] = array_key_exists($key, $stored) ? (bool) $stored[$key] : $default;
        }

        return $resolved;
    }

    public function avatarUrl(): ?string
    {
        if (! is_string($this->avatar_path) || $this->avatar_path === '') {
            return null;
        }

        $scheme = parse_url($this->avatar_path, PHP_URL_SCHEME);
        if (in_array(strtolower((string) $scheme), ['http', 'https'], true)) {
            return $this->avatar_path;
        }

        if (file_exists(public_path('storage'))) {
            $version = $this->updated_at?->getTimestamp() ?? 1;

            return asset('storage/'.ltrim($this->avatar_path, '/')).'?v='.$version;
        }

        return Storage::disk('public')->url($this->avatar_path);
    }

    /**
     * Determine whether the user is an administrator.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Determine whether the user is an administrator holding an active Shop Owner membership.
     */
    public function isShopOwner(): bool
    {
        return $this->isAdmin() && app(BusinessAccessService::class)->isShopOwner($this);
    }

    /**
     * Determine whether the user is a seller.
     */
    public function isSeller(): bool
    {
        return $this->role === 'seller';
    }

    /**
     * Determine whether the account is currently suspended.
     */
    public function isSuspended(): bool
    {
        return Schema::hasColumn('users', 'suspended_at')
            && $this->getAttribute('suspended_at') !== null;
    }

    /**
     * Determine whether the user is a staff member.
     */
    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    /**
     * Determine whether the user is a shopkeeper (seller or staff).
     */
    public function isShopkeeper(): bool
    {
        return in_array($this->role, ['seller', 'staff'], true);
    }

    /**
     * Determine whether the user has the default customer role.
     */
    public function isCustomer(): bool
    {
        return in_array($this->role, ['customer', 'user'], true)
            || $this->role === null
            || $this->role === '';
    }

    /**
     * Scope a query to customer accounts, including legacy unassigned roles.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereIn('role', ['customer', 'user'])
                ->orWhereNull('role')
                ->orWhere('role', '');
        });
    }

    /**
     * @return HasMany<BusinessMembership, $this>
     */
    public function businessMemberships(): HasMany
    {
        return $this->hasMany(BusinessMembership::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function sellerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function employeeSales(): HasMany
    {
        return $this->hasMany(Order::class, 'employee_seller_id');
    }

    /**
     * @return BelongsToMany<PetListing, $this>
     */
    public function savedPets(): BelongsToMany
    {
        return $this->belongsToMany(PetListing::class, 'saved_pets')->withTimestamps();
    }

    /**
     * @return HasMany<PetListing, $this>
     */
    public function petListings(): HasMany
    {
        return $this->hasMany(PetListing::class, 'seller_id');
    }

    /**
     * @return HasMany<AdoptionInquiry, $this>
     */
    public function submittedAdoptionInquiries(): HasMany
    {
        return $this->hasMany(AdoptionInquiry::class, 'applicant_user_id');
    }

    /**
     * @return HasManyThrough<AdoptionInquiry, PetListing, $this>
     */
    public function receivedAdoptionInquiries(): HasManyThrough
    {
        return $this->hasManyThrough(
            AdoptionInquiry::class,
            PetListing::class,
            'seller_id',
            'pet_listing_id',
            'id',
            'id',
        );
    }

    /**
     * @return HasMany<ListingModerationAction, $this>
     */
    public function listingModerationActions(): HasMany
    {
        return $this->hasMany(ListingModerationAction::class, 'admin_user_id');
    }

    /**
     * @return HasMany<UserDeviceSession, $this>
     */
    public function deviceSessions(): HasMany
    {
        return $this->hasMany(UserDeviceSession::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
