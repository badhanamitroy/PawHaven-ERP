<?php

namespace App\Enums;

enum PaymentRefundStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Refunded = 'refunded';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Refund requested',
            self::Approved => 'Approved for payout',
            self::Refunded => 'Refund completed',
            self::Rejected => 'Refund rejected',
        };
    }

    public function isActiveReservation(): bool
    {
        return in_array($this, [self::Requested, self::Approved, self::Refunded], true);
    }
}
