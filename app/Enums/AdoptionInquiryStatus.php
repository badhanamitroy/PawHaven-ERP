<?php

namespace App\Enums;

enum AdoptionInquiryStatus: string
{
    case Pending = 'pending';
    case Reviewing = 'reviewing';
    case Coordinating = 'coordinating';
    case Recommended = 'recommended';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Closed = 'closed';

    public function canReply(): bool
    {
        return in_array($this, [
            self::Pending,
            self::Reviewing,
            self::Coordinating,
            self::Recommended,
        ], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Accepted,
            self::Declined,
            self::Withdrawn,
            self::Closed,
        ], true);
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return false;
        }

        return match ($this) {
            self::Pending => in_array($next, [
                self::Reviewing,
                self::Coordinating,
                self::Recommended,
                self::Accepted,
                self::Declined,
                self::Withdrawn,
                self::Closed,
            ], true),
            self::Reviewing => in_array($next, [
                self::Coordinating,
                self::Recommended,
                self::Accepted,
                self::Declined,
                self::Withdrawn,
                self::Closed,
            ], true),
            self::Coordinating => in_array($next, [
                self::Recommended,
                self::Accepted,
                self::Declined,
                self::Withdrawn,
                self::Closed,
            ], true),
            self::Recommended => in_array($next, [
                self::Coordinating,
                self::Accepted,
                self::Declined,
                self::Withdrawn,
                self::Closed,
            ], true),
            self::Accepted, self::Declined, self::Withdrawn, self::Closed => false,
        };
    }
}
