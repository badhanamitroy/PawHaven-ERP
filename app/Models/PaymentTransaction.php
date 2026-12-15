<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentSource;
use App\Enums\PaymentTransactionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property int $order_id
 * @property string|null $submission_key
 * @property string|null $transaction_reference
 * @property string|null $reference_hash
 * @property PaymentMethod $payment_method
 * @property int $amount_minor
 * @property string $currency
 * @property PaymentTransactionStatus $status
 * @property PaymentSource $source
 * @property int $recorded_by_user_id
 * @property int|null $verified_by_user_id
 * @property CarbonImmutable|null $verified_at
 * @property string|null $verification_note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 * @property-read User $recordedBy
 * @property-read User|null $verifiedBy
 * @property-read Collection<int, PaymentTransactionEvent> $events
 * @property-read Collection<int, PaymentRefundTransaction> $refunds
 */
class PaymentTransaction extends Model
{
    protected $fillable = [
        'order_id',
        'submission_key',
        'transaction_reference',
        'reference_hash',
        'payment_method',
        'amount_minor',
        'currency',
        'status',
        'source',
        'recorded_by_user_id',
        'verified_by_user_id',
        'verified_at',
        'verification_note',
    ];

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'source' => PaymentSource::class,
            'status' => PaymentTransactionStatus::class,
            'amount_minor' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payment transactions are changed only through the payment lifecycle service.'));
        static::deleting(fn () => throw new LogicException('Payment transaction records are retained for audit history.'));
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    /**
     * @return HasMany<PaymentTransactionEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentTransactionEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<PaymentRefundTransaction, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefundTransaction::class)->orderBy('created_at')->orderBy('id');
    }
}
