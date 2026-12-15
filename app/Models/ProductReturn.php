<?php

namespace App\Models;

use App\Enums\ProductReturnStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property int $order_id
 * @property int $order_item_id
 * @property int $product_id
 * @property int $company_id
 * @property int|null $branch_id
 * @property int|null $activity_branch_id
 * @property int $requested_by_user_id
 * @property int|null $reviewed_by_user_id
 * @property int|null $received_by_user_id
 * @property string $submission_key
 * @property string|null $receipt_submission_key
 * @property ProductReturnStatus $status
 * @property int $requested_quantity
 * @property int $received_quantity
 * @property int $resellable_quantity
 * @property int $damaged_quantity
 * @property string $reason
 * @property string|null $review_note
 * @property string|null $receipt_note
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $received_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 * @property-read OrderItem $orderItem
 * @property-read Product $product
 * @property-read Company $company
 * @property-read Branch|null $branch
 * @property-read User $requestedBy
 * @property-read User|null $reviewedBy
 * @property-read User|null $receivedBy
 * @property-read Collection<int, ProductReturnEvent> $events
 */
class ProductReturn extends Model
{
    protected $table = 'product_returns';

    protected $fillable = [
        'order_id',
        'order_item_id',
        'product_id',
        'company_id',
        'branch_id',
        'activity_branch_id',
        'requested_by_user_id',
        'reviewed_by_user_id',
        'received_by_user_id',
        'submission_key',
        'receipt_submission_key',
        'status',
        'requested_quantity',
        'received_quantity',
        'resellable_quantity',
        'damaged_quantity',
        'reason',
        'review_note',
        'receipt_note',
        'requested_at',
        'reviewed_at',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductReturnStatus::class,
            'requested_quantity' => 'integer',
            'received_quantity' => 'integer',
            'resellable_quantity' => 'integer',
            'damaged_quantity' => 'integer',
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Return records change only through the return workflow service.'));
        static::deleting(fn () => throw new LogicException('Return records are retained for audit history.'));
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }

    /**
     * @return HasMany<ProductReturnEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ProductReturnEvent::class)->orderBy('created_at')->orderBy('id');
    }
}
