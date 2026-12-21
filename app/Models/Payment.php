<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Enums\RefundStatus;
use Novasemantics\Payngin\Money\Currency;
use Novasemantics\Payngin\Money\Money;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'ulid',
        'gateway',
        'reference',
        'gateway_reference',
        'transaction_id',
        'amount',
        'currency',
        'status',
        'gateway_status',
        'failure_reason',
        'request_payload',
        'response_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PaymentStatus::class,
            'request_payload' => 'array',
            'response_payload' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function money(): Money
    {
        return Money::of($this->amount, Currency::from($this->currency));
    }

    public function lookupReference(): string
    {
        return $this->gateway_reference ?: $this->reference;
    }

    public function refundedTotal(): int
    {
        if ($this->relationLoaded('refunds')) {
            return (int) $this->refunds
                ->filter(static fn (Refund $refund): bool => $refund->status === RefundStatus::Completed)
                ->sum('amount');
        }

        return (int) $this->refunds()
            ->where('status', RefundStatus::Completed->value)
            ->sum('amount');
    }

    public function refundedMoney(): Money
    {
        return Money::of($this->refundedTotal(), Currency::from($this->currency));
    }

    public function refundableAmount(): int
    {
        return max(0, $this->amount - $this->refundedTotal());
    }
}
