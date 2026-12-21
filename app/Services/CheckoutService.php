<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Novasemantics\Payngin\Data\Capabilities;
use Novasemantics\Payngin\Data\Initiation;
use Novasemantics\Payngin\Data\PaymentRequest;
use Novasemantics\Payngin\Data\PaymentResult;
use Novasemantics\Payngin\Data\RefundResult;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Enums\RefundStatus;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Novasemantics\Payngin\Money\Money;
use Novasemantics\Payngin\Payngin;
use Throwable;

class CheckoutService
{
    public function createOrder(
        Product $product,
        int $quantity,
        string $customerName,
        ?string $customerEmail = null,
        ?string $customerPhone = null,
    ): Order {
        return DB::transaction(function () use ($product, $quantity, $customerName, $customerEmail, $customerPhone): Order {
            $lineTotal = $product->price * $quantity;

            do {
                $orderNumber = 'ORD-'.strtoupper(Str::random(6));
            } while (Order::query()->where('order_number', $orderNumber)->exists());

            $order = Order::query()->create([
                'order_number' => $orderNumber,
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'customer_phone' => $customerPhone,
                'total' => $lineTotal,
                'currency' => 'NPR',
                'status' => 'pending',
            ]);

            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $product->price,
                'quantity' => $quantity,
                'line_total' => $lineTotal,
            ]);

            $this->activity($order, 'order.created', "Order placed — {$quantity} × {$product->name} (".Money::npr($lineTotal)->format().')', [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'total' => $lineTotal,
            ]);

            return $order;
        });
    }

    public function startPayment(Order $order, string $gateway): Initiation
    {
        $order->loadMissing('items');

        do {
            $reference = $order->order_number.'-'.strtoupper(Str::random(4));
        } while (Payment::query()->where('reference', $reference)->exists());

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'ulid' => (string) Str::ulid(),
            'gateway' => $gateway,
            'reference' => $reference,
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => PaymentStatus::Pending,
        ]);

        $request = PaymentRequest::make(Money::npr($order->total), $reference)
            ->description('Order '.$order->order_number)
            ->customer($order->customer_name, $order->customer_email, $order->customer_phone)
            ->returnUrl(route('payments.callback', [
                'gateway' => $gateway,
                'order' => $order->order_number,
            ]));

        try {
            $driver = app(Payngin::class)->driver($gateway);
            $initiation = $driver->createPayment($request);
        } catch (PaynginException $exception) {
            $this->failInitiation($payment, $order, $gateway, $exception);

            throw $exception;
        } catch (Throwable $exception) {
            $this->failInitiation($payment, $order, $gateway, $exception);

            throw $exception;
        }

        $payment->update([
            'request_payload' => $initiation->toArray(),
            'gateway_reference' => $initiation->gatewayReference,
        ]);

        if ($order->status !== OrderStatus::Pending) {
            $order->status = OrderStatus::Pending;
            $order->save();
        }

        $this->activity($order, 'payment.initiated', 'Payment initiated via '.$this->gatewayLabel($gateway), [
            'payment' => $payment->ulid,
            'gateway' => $gateway,
            'reference' => $reference,
            'initiation' => $initiation->type->value,
        ]);

        return $initiation;
    }

    /**
     * Persist a lookup/verify result onto the demo payment and order.
     */
    public function applyResult(Payment $payment, PaymentResult $result): void
    {
        if ($result->amount !== null && ! $result->amount->equals($payment->money())) {
            $result = new PaymentResult(
                status: PaymentStatus::Ambiguous,
                amount: $result->amount,
                reference: $result->reference,
                transactionId: $result->transactionId,
                gatewayStatus: $result->gatewayStatus,
                raw: $result->raw,
                failureReason: 'amount_mismatch',
            );
        }

        $previousStatus = $payment->status;

        $payment->fill([
            'status' => $result->status,
            'gateway_status' => $result->gatewayStatus,
            'transaction_id' => $result->transactionId ?? $payment->transaction_id,
            'failure_reason' => $result->failureReason,
            'response_payload' => $result->raw,
        ]);
        $payment->save();

        $order = $payment->order;

        if ($order === null) {
            return;
        }

        $order->status = OrderStatus::fromPaymentStatus($result->status);

        if ($result->status === PaymentStatus::Paid && $order->paid_at === null) {
            $order->paid_at = now();
        }

        $order->save();

        if ($previousStatus !== $result->status) {
            $this->activity($order, 'payment.status', "Payment status: {$previousStatus->value} → {$result->status->value}", [
                'payment' => $payment->ulid,
                'gateway' => $payment->gateway,
                'from' => $previousStatus->value,
                'to' => $result->status->value,
            ]);
        }

        if ($result->status === PaymentStatus::Paid && $previousStatus !== PaymentStatus::Paid) {
            $this->activity($order, 'payment.completed', 'Payment confirmed — '.Money::npr($payment->amount)->format(), [
                'payment' => $payment->ulid,
                'gateway' => $payment->gateway,
                'gateway_reference' => $payment->gateway_reference,
                'transaction_id' => $payment->transaction_id,
            ]);
        }
    }

    /**
     * Store a demo refund row and update payment/order status plus activity.
     */
    public function applyRefundResult(Payment $payment, Money $money, ?string $reason, RefundResult $result): Refund
    {
        $refund = Refund::query()->create([
            'payment_id' => $payment->id,
            'ulid' => (string) Str::ulid(),
            'amount' => $money->amount(),
            'currency' => $money->currency()->value,
            'status' => $result->status,
            'reason' => $reason,
            'transaction_id' => $result->transactionId ?? $payment->transaction_id,
            'gateway_status' => $result->gatewayStatus,
            'failure_reason' => $result->failureReason,
            'raw' => $result->raw,
        ]);

        $order = $payment->order;

        if ($result->status === RefundStatus::Completed) {
            $payment->unsetRelation('refunds');
            $refundedTotal = $payment->refundedTotal();

            $newStatus = match (true) {
                $refundedTotal >= $payment->amount => PaymentStatus::Refunded,
                $refundedTotal > 0 => PaymentStatus::PartiallyRefunded,
                default => $payment->status,
            };

            $payment->status = $newStatus;
            $payment->save();

            if ($order !== null) {
                $order->status = OrderStatus::fromPaymentStatus($newStatus);
                $order->save();

                $this->activity($order, 'refund.completed', 'Refund completed — '.Money::npr($money->amount())->format(), [
                    'refund' => $refund->ulid,
                    'payment' => $payment->ulid,
                    'gateway' => $payment->gateway,
                    'transaction_id' => $refund->transaction_id,
                    'gateway_status' => $refund->gateway_status,
                ]);
            }
        } elseif ($order !== null) {
            $this->activity(
                $order,
                'refund.failed',
                'Refund failed'.($result->failureReason !== null ? " ({$result->failureReason})" : ''),
                [
                    'refund' => $refund->ulid,
                    'payment' => $payment->ulid,
                    'gateway' => $payment->gateway,
                    'reason' => $result->failureReason,
                ],
            );
        }

        return $refund;
    }

    /**
     * All gateways (configured or not) with their live capabilities when configured.
     *
     * @return array<string, array<string, mixed>>
     */
    public function gatewayCatalog(): array
    {
        $available = app(Payngin::class)->available();
        $catalog = [];

        foreach ((array) config('gateways', []) as $key => $meta) {
            if (! is_string($key) || ! is_array($meta)) {
                continue;
            }

            $capabilities = $available[$key] ?? null;

            $catalog[$key] = [
                'key' => $key,
                'label' => (string) ($meta['label'] ?? ucfirst($key)),
                'tagline' => (string) ($meta['tagline'] ?? ''),
                'emoji' => (string) ($meta['emoji'] ?? '💳'),
                'color' => (string) ($meta['color'] ?? '#334155'),
                'hint' => (string) ($meta['hint'] ?? ''),
                'available' => $capabilities instanceof Capabilities,
                'capabilities' => $capabilities?->toArray(),
                'capability_labels' => $capabilities instanceof Capabilities ? $this->capabilityLabels($capabilities) : [],
            ];
        }

        return $catalog;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function availableGateways(): array
    {
        return array_filter($this->gatewayCatalog(), static fn (array $gateway): bool => $gateway['available']);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function activity(Order $order, string $type, string $message, array $meta = []): OrderActivity
    {
        return $order->activities()->create([
            'type' => $type,
            'message' => $message,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    /**
     * Query the provider for the most recent pending/ambiguous payment of the order.
     *
     * @return string|null The provider status after lookup, or null when nothing is pending.
     */
    public function refreshOrderPayment(Order $order): ?string
    {
        $payment = $order->payments()
            ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Ambiguous->value])
            ->latest('id')
            ->first();

        if ($payment === null) {
            return null;
        }

        $result = app(Payngin::class)
            ->driver($payment->gateway)
            ->lookup($payment->lookupReference(), $payment->money());

        $this->applyResult($payment, $result);

        return $payment->fresh()?->status->value;
    }

    public function gatewayLabel(string $gateway): string
    {
        return (string) config("gateways.{$gateway}.label", ucfirst($gateway));
    }

    /**
     * @return list<string>
     */
    private function capabilityLabels(Capabilities $capabilities): array
    {
        $labels = [];

        if ($capabilities->refunds) {
            $labels[] = $capabilities->partialRefunds ? 'Refunds (full + partial)' : 'Refunds';
        }

        if ($capabilities->statusLookup) {
            $labels[] = 'Status lookup';
        }

        return $labels;
    }

    private function failInitiation(Payment $payment, Order $order, string $gateway, Throwable $exception): void
    {
        $payment->update([
            'status' => PaymentStatus::Failed,
            'failure_reason' => 'initiation_failed',
        ]);

        $order->update(['status' => OrderStatus::Failed]);

        $this->activity(
            $order,
            'payment.failed',
            'Payment could not be started via '.$this->gatewayLabel($gateway).': '.$exception->getMessage(),
            [
                'payment' => $payment->ulid,
                'gateway' => $gateway,
                'reference' => $payment->reference,
                'failure_reason' => 'initiation_failed',
            ],
        );
    }
}
