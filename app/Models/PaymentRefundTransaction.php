<?php

namespace App\Models;

use App\Enums\PaymentRefundStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property int $payment_transaction_id
 * @property string $submission_key
 * @property string|null $original_transaction_reference
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $refund_method
 * @property string|null $external_reference
 * @property PaymentRefundStatus $status
 * @property string $reason
 * @property int $initiated_by_user_id
 * @property int|null $approved_by_user_id
 * @property CarbonImmutable|null $approved_at
 * @property string|null $approval_note
 * @property int|null $completed_by_user_id
 * @property string|null $completion_note
 * @property CarbonImmutable|null $refunded_at
 * @property int|null $rejected_by_user_id
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PaymentTransaction $paymentTransaction
 * @property-read User $initiatedBy
 * @property-read User|null $approvedBy
 * @property-read User|null $completedBy
 * @property-read User|null $rejectedBy
 * @property-read Collection<int, PaymentRefundTransactionEvent> $events
 */
class PaymentRefundTransaction extends Model
{
    protected $fillable = [
        'payment_transaction_id',
        'submission_key',
        'original_transaction_reference',
        'amount_minor',
        'currency',
        'refund_method',
        'external_reference',
        'status',
        'reason',
        'initiated_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'approval_note',
        'completed_by_user_id',
        'completion_note',
        'refunded_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejection_note',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'status' => PaymentRefundStatus::class,
            'approved_at' => 'datetime',
            'refunded_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Refund records are changed only through the refund lifecycle service.'));
        static::deleting(fn () => throw new LogicException('Refund records are retained for audit history.'));
    }

    /**
     * @return BelongsTo<PaymentTransaction, $this>
     */
    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by_user_id');
    }

    /**
     * @return HasMany<PaymentRefundTransactionEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentRefundTransactionEvent::class)->orderBy('created_at')->orderBy('id');
    }
}
