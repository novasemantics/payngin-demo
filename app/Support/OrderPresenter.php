<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Money\Money;

final class OrderPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function product(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'category' => $product->category,
            'description' => $product->description,
            'price' => $product->price,
            'price_formatted' => $product->money()->format(),
            'emoji' => $product->emoji,
            'checkout_url' => route('checkout.show', $product),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function order(Order $order, bool $detailed = true): array
    {
        $order->loadMissing([
            'items',
            'payments' => static fn ($query) => $query->with('refunds')->latest('id'),
            'activities' => static fn ($query) => $query->latest('id'),
        ]);

        $latestPayment = $order->payments->first();

        return [
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'status_tone' => $order->status->tone(),
            'customer' => [
                'name' => $order->customer_name,
                'email' => $order->customer_email,
                'phone' => $order->customer_phone,
            ],
            'total' => $order->total,
            'total_formatted' => $order->money()->format(),
            'currency' => $order->currency,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'can_retry' => $order->status->isRetryable(),
            'items' => $order->items->map(static fn (OrderItem $item): array => [
                'product_id' => $item->product_id,
                'name' => $item->product_name,
                'unit_price' => $item->unit_price,
                'unit_price_formatted' => Money::npr($item->unit_price)->format(),
                'quantity' => $item->quantity,
                'line_total' => $item->line_total,
                'line_total_formatted' => $item->lineMoney()->format(),
            ])->values()->all(),
            'latest_payment' => $latestPayment instanceof Payment ? self::payment($latestPayment, $detailed) : null,
            'payments' => $order->payments->map(static fn (Payment $payment): array => self::payment($payment, $detailed))->values()->all(),
            'activities' => $detailed
                ? $order->activities->map(static fn (OrderActivity $activity): array => [
                    'type' => $activity->type,
                    'message' => $activity->message,
                    'meta' => $activity->meta,
                    'created_at' => $activity->created_at?->toIso8601String(),
                ])->values()->all()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payment(Payment $payment, bool $detailed = true): array
    {
        $refundedAmount = $payment->refundedTotal();
        $refundable = max(0, $payment->amount - $refundedAmount);

        $data = [
            'ulid' => $payment->ulid,
            'gateway' => $payment->gateway,
            'gateway_label' => (string) config("gateways.{$payment->gateway}.label", ucfirst($payment->gateway)),
            'reference' => $payment->reference,
            'gateway_reference' => $payment->gateway_reference,
            'transaction_id' => $payment->transaction_id,
            'amount' => $payment->amount,
            'amount_formatted' => $payment->money()->format(),
            'currency' => $payment->currency,
            'status' => $payment->status->value,
            'status_label' => self::paymentStatusLabel($payment->status),
            'status_tone' => self::paymentStatusTone($payment->status),
            'gateway_status' => $payment->gateway_status,
            'failure_reason' => $payment->failure_reason,
            'created_at' => $payment->created_at?->toIso8601String(),
            'refunded_amount' => $refundedAmount,
            'refunded_amount_formatted' => Money::of($refundedAmount, $payment->money()->currency())->format(),
            'refundable_amount' => $refundable,
            'refundable_amount_formatted' => Money::of($refundable, $payment->money()->currency())->format(),
            'refunds' => $payment->refunds->map(static fn (Refund $refund): array => [
                'ulid' => $refund->ulid,
                'amount' => $refund->amount,
                'amount_formatted' => $refund->money()->format(),
                'status' => $refund->status->value,
                'reason' => $refund->reason,
                'transaction_id' => $refund->transaction_id,
                'gateway_status' => $refund->gateway_status,
                'failure_reason' => $refund->failure_reason,
                'created_at' => $refund->created_at?->toIso8601String(),
            ])->values()->all(),
        ];

        if ($detailed) {
            $data['request_payload'] = $payment->request_payload;
            $data['response_payload'] = $payment->response_payload;
        }

        return $data;
    }

    public static function paymentStatusLabel(PaymentStatus $status): string
    {
        return match ($status) {
            PaymentStatus::Pending => 'Awaiting payment',
            PaymentStatus::Paid => 'Paid',
            PaymentStatus::Failed => 'Failed',
            PaymentStatus::Canceled => 'Canceled',
            PaymentStatus::Expired => 'Expired',
            PaymentStatus::Ambiguous => 'Needs review',
            PaymentStatus::PartiallyRefunded => 'Partially refunded',
            PaymentStatus::Refunded => 'Refunded',
        };
    }

    public static function paymentStatusTone(PaymentStatus $status): string
    {
        return match ($status) {
            PaymentStatus::Paid => 'success',
            PaymentStatus::Pending, PaymentStatus::Ambiguous => 'warning',
            PaymentStatus::Failed => 'danger',
            PaymentStatus::Canceled, PaymentStatus::Expired => 'neutral',
            PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded => 'info',
        };
    }

    public static function paymentStatusIsLookup(PaymentStatus $status): bool
    {
        return $status->isPending();
    }

    public static function paymentStatusIsRefundable(PaymentStatus $status): bool
    {
        return in_array($status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true);
    }
}
