<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Novasemantics\Payngin\Enums\RefundStatus;
use Novasemantics\Payngin\Money\Currency;
use Novasemantics\Payngin\Money\Money;

class Refund extends Model
{
    protected $fillable = [
        'payment_id',
        'ulid',
        'amount',
        'currency',
        'status',
        'reason',
        'transaction_id',
        'gateway_status',
        'failure_reason',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => RefundStatus::class,
            'raw' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function money(): Money
    {
        return Money::of($this->amount, Currency::from($this->currency));
    }
}
