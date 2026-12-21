<?php

namespace App\Enums;

use Novasemantics\Payngin\Enums\PaymentStatus;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Canceled = 'canceled';
    case Expired = 'expired';
    case Ambiguous = 'ambiguous';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    public static function fromPaymentStatus(PaymentStatus $status): self
    {
        return match ($status) {
            PaymentStatus::Pending => self::Pending,
            PaymentStatus::Paid => self::Paid,
            PaymentStatus::Failed => self::Failed,
            PaymentStatus::Canceled => self::Canceled,
            PaymentStatus::Expired => self::Expired,
            PaymentStatus::Ambiguous => self::Ambiguous,
            PaymentStatus::PartiallyRefunded => self::PartiallyRefunded,
            PaymentStatus::Refunded => self::Refunded,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting payment',
            self::Paid => 'Paid',
            self::Failed => 'Payment failed',
            self::Canceled => 'Canceled',
            self::Expired => 'Expired',
            self::Ambiguous => 'Needs review',
            self::PartiallyRefunded => 'Partially refunded',
            self::Refunded => 'Refunded',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Pending, self::Ambiguous => 'warning',
            self::Canceled, self::Expired => 'neutral',
            self::Failed => 'danger',
            self::PartiallyRefunded, self::Refunded => 'info',
        };
    }

    public function isRetryable(): bool
    {
        return in_array($this, [self::Pending, self::Failed, self::Canceled, self::Expired, self::Ambiguous], true);
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::PartiallyRefunded, self::Refunded], true);
    }
}
