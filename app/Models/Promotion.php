<?php

namespace App\Models;

use App\Models\Concerns\BusinessBranchScoped;
use App\Models\Concerns\HasBusinessScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $branch_id
 * @property string $name
 * @property string|null $description
 * @property string $discount_type
 * @property int $discount_value
 * @property int $minimum_purchase_minor
 * @property int|null $maximum_discount_minor
 * @property int $priority
 * @property string $sales_channel
 * @property bool $stack_with_coupon
 * @property int|null $usage_limit
 * @property bool $is_active
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property string $currency
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Product> $products
 * @property-read Collection<int, ProductCategory> $categories
 */
class Promotion extends Model implements BusinessBranchScoped
{
    use HasBusinessScope;

    protected $fillable = [
        'company_id', 'branch_id', 'name', 'description', 'discount_type', 'discount_value',
        'minimum_purchase_minor', 'maximum_discount_minor', 'priority', 'sales_channel',
        'stack_with_coupon', 'usage_limit', 'is_active', 'starts_at', 'ends_at', 'currency',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer', 'minimum_purchase_minor' => 'integer',
            'maximum_discount_minor' => 'integer', 'priority' => 'integer', 'usage_limit' => 'integer',
            'stack_with_coupon' => 'boolean', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    public function businessBranchColumn(): ?string
    {
        return 'branch_id';
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'promotion_products');
    }

    /**
     * @return BelongsToMany<ProductCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'promotion_categories');
    }
}
