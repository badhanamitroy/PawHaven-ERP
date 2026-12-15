<?php

namespace App\Models;

use App\Models\Concerns\BusinessBranchScoped;
use App\Models\Concerns\HasBusinessScope;
use App\Services\BusinessAccessService;
use App\Services\CurrencyPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $branch_id
 * @property int $product_category_id
 * @property string $name
 * @property string $slug
 * @property string $sku
 * @property string|null $short_description
 * @property string|null $description
 * @property string|null $brand
 * @property string|null $product_type
 * @property int $price_minor
 * @property int|null $sale_price_minor
 * @property int|null $cost_price_minor
 * @property int $tax_rate_bps
 * @property int $stock_quantity
 * @property int $low_stock_threshold
 * @property bool $is_published
 * @property bool $is_featured
 * @property bool $is_physical
 * @property int|null $weight_grams
 * @property int|null $length_mm
 * @property int|null $width_mm
 * @property int|null $height_mm
 * @property string|null $image_path
 * @property string|null $ingredients
 * @property string|null $storage_instructions
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProductCategory $category
 * @property-read Collection<int, OrderItem> $orderItems
 */
class Product extends Model implements BusinessBranchScoped
{
    use HasBusinessScope;

    protected static function booted(): void
    {
        static::creating(function (Product $product): void {
            $policy = app(CurrencyPolicy::class);
            $currency = $policy->current();
            $policy->assertCanCreateIn($currency);
            $product->setAttribute('currency', $currency);
        });
    }

    /**
     * Sensitive cost price is excluded from mass assignment and default serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'cost_price_minor',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'product_category_id',
        'name',
        'slug',
        'sku',
        'short_description',
        'description',
        'brand',
        'product_type',
        'price_minor',
        'sale_price_minor',
        'tax_rate_bps',
        'stock_quantity',
        'low_stock_threshold',
        'is_published',
        'is_featured',
        'is_physical',
        'weight_grams',
        'length_mm',
        'width_mm',
        'height_mm',
        'image_path',
        'ingredients',
        'storage_instructions',
        'meta_title',
        'meta_description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'sale_price_minor' => 'integer',
            'cost_price_minor' => 'integer',
            'tax_rate_bps' => 'integer',
            'stock_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_physical' => 'boolean',
            'weight_grams' => 'integer',
            'length_mm' => 'integer',
            'width_mm' => 'integer',
            'height_mm' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function canViewCostPrice(?User $user): bool
    {
        return $user instanceof User
            && app(BusinessAccessService::class)->canManageCompany($user, (int) $this->company_id);
    }

    /**
     * @throws AuthorizationException
     */
    public function ownerCostPriceMinor(User $actor): ?int
    {
        if (! $this->canViewCostPrice($actor)) {
            throw new AuthorizationException('Only the Shop Owner can view product cost price.');
        }

        return $this->cost_price_minor;
    }

    /**
     * @throws AuthorizationException
     */
    public function setOwnerCostPriceMinor(User $actor, ?int $costPriceMinor): self
    {
        if (! $this->canViewCostPrice($actor)) {
            throw new AuthorizationException('Only the Shop Owner can modify product cost price.');
        }

        return $this->forceFill([
            'cost_price_minor' => $costPriceMinor,
        ]);
    }

    public function businessBranchColumn(): ?string
    {
        return 'branch_id';
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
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
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<InventoryMovement, $this>
     */
    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /**
     * @return HasMany<BranchProductPrice, $this>
     */
    public function branchPrices(): HasMany
    {
        return $this->hasMany(BranchProductPrice::class);
    }

    /**
     * @return HasMany<ProductReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(ProductReturn::class);
    }

    /**
     * Determine if product has low stock.
     */
    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->low_stock_threshold;
    }

    /**
     * Determine if product is out of stock.
     */
    public function isOutOfStock(): bool
    {
        return $this->stock_quantity <= 0;
    }

    /**
     * Scope for published products.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->whereNull('archived_at')
            ->whereHas('company', fn (Builder $company) => $company->where('is_active', true))
            ->whereHas('category', fn (Builder $category) => $category->where('is_active', true)
                ->whereColumn('product_categories.company_id', 'products.company_id'))
            ->where(function (Builder $scope): void {
                $scope->whereNull('branch_id')->orWhereHas('branch', function (Builder $branch): void {
                    $branch->where('is_active', true)->whereColumn('branches.company_id', 'products.company_id');
                });
            });
    }

    public function isPurchasable(): bool
    {
        return $this->is_published && $this->archived_at === null;
    }

    /**
     * Scope for low stock products.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
    }
}
