@extends('layouts.app')

@section('title', 'Order '.$order->order_number)

@section('content')
    <a class="back-link" href="{{ route('shop.index') }}">← Continue shopping</a>

    @php
        $latest = $order->payments->first();
        $status = $order->status;
        $tone = $status->tone();
    @endphp

    <section class="status-hero status-border-{{ $tone }}">
        <div class="status-icon tone-{{ $tone }}">
            @if ($status->isSettled())
                ✓
            @elseif ($status === \App\Enums\OrderStatus::Pending)
                …
            @else
                !
            @endif
        </div>
        <div class="status-copy">
            <span class="eyebrow">Order {{ $order->order_number }}</span>
            <h1>{{ $status->label() }}</h1>
            <p>
                @switch($status)
                    @case(\App\Enums\OrderStatus::Pending)
                        We haven't received a confirmed payment yet. Finish the payment on the gateway page — if you already paid, check the status again.
                        @break
                    @case(\App\Enums\OrderStatus::Paid)
                        Payment confirmed by the gateway. This order is settled.
                        @break
                    @case(\App\Enums\OrderStatus::Failed)
                        The payment did not go through. You can try again with any configured gateway.
                        @break
                    @case(\App\Enums\OrderStatus::Canceled)
                        The payment was cancelled before it completed.
                        @break
                    @case(\App\Enums\OrderStatus::Expired)
                        The payment session expired. Start a fresh attempt below.
                        @break
                    @case(\App\Enums\OrderStatus::Ambiguous)
                        The gateway gave an unclear response. Check the status again or wait for reconciliation.
                        @break
                    @default
                        A refund has been processed for this order.
                @endswitch
            </p>
        </div>
        <div class="status-actions">
            @if ($latest && $latest->status->isPending())
                <form method="POST" action="{{ route('orders.refresh', $order) }}">
                    @csrf
                    <button class="btn btn-secondary" type="submit">Check payment status</button>
                </form>
            @endif
        </div>
    </section>

    <div class="split">
        <section class="panel">
            <span class="eyebrow">Items</span>
            <table class="table">
                <thead>
                <tr><th>Item</th><th class="right">Qty</th><th class="right">Total</th></tr>
                </thead>
                <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>
                            <strong>{{ $item->product_name }}</strong>
                            <div class="muted small">{{ \Novasemantics\Payngin\Money\Money::npr($item->unit_price)->format() }} each</div>
                        </td>
                        <td class="right">{{ $item->quantity }}</td>
                        <td class="right">{{ $item->lineMoney()->format() }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr><td colspan="2">Total</td><td class="right"><strong>{{ $order->money()->format() }}</strong></td></tr>
                </tfoot>
            </table>

            <div class="meta-grid">
                <div><span class="label">Name</span><span>{{ $order->customer_name }}</span></div>
                @if ($order->customer_email)
                    <div><span class="label">Email</span><span>{{ $order->customer_email }}</span></div>
                @endif
                @if ($order->customer_phone)
                    <div><span class="label">Phone</span><span>{{ $order->customer_phone }}</span></div>
                @endif
                <div><span class="label">Placed</span><span>{{ $order->created_at->format('M j, Y · g:i A') }}</span></div>
                @if ($order->paid_at)
                    <div><span class="label">Paid</span><span>{{ $order->paid_at->format('M j, Y · g:i A') }}</span></div>
                @endif
            </div>
        </section>

        <aside class="panel">
            <span class="eyebrow">Payment {{ $order->payments->count() > 1 ? 'attempts' : 'attempt' }}</span>

            @forelse ($order->payments as $payment)
                <div class="payment-line">
                    <div class="payment-line-top">
                        <span class="gateway-pill">
                            <span class="dot" style="background: {{ config("gateways.{$payment->gateway}.color", '#64748b') }}"></span>
                            {{ config("gateways.{$payment->gateway}.label", ucfirst($payment->gateway)) }}
                        </span>
                        <span class="badge tone-{{ \App\Support\OrderPresenter::paymentStatusTone($payment->status) }}">
                            {{ \App\Support\OrderPresenter::paymentStatusLabel($payment->status) }}
                        </span>
                    </div>
                    <div class="payment-line-meta">
                        <span>{{ $payment->money()->format() }}</span>
                        <span>Ref · <code>{{ $payment->reference }}</code></span>
                        @if ($payment->gateway_reference)
                            <span>Gateway ref · <code>{{ $payment->gateway_reference }}</code></span>
                        @endif
                        @if ($payment->transaction_id)
                            <span>Transaction · <code>{{ $payment->transaction_id }}</code></span>
                        @endif
                    </div>
                    @if ($payment->failure_reason)
                        <div class="small muted">Reason: {{ $payment->failure_reason }}</div>
                    @endif
                    <div class="small muted">{{ $payment->created_at?->format('M j, Y · g:i A') }}</div>
                </div>
            @empty
                <p class="muted">No payment attempts yet.</p>
            @endforelse

            @if ($order->status->isRetryable() && $available !== [])
                <hr class="rule">
                <form method="POST" action="{{ route('orders.retry', $order) }}" class="form">
                    @csrf
                    <label class="field">
                        <span>{{ $latest ? 'Try another payment' : 'Choose a payment method' }}</span>
                        <select name="gateway">
                            @foreach ($available as $key => $gateway)
                                <option value="{{ $key }}">{{ $gateway['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn btn-primary btn-block" type="submit">Pay {{ $order->money()->format() }}</button>
                </form>
            @endif

            <hr class="rule">
            <a class="btn btn-ghost btn-block" href="{{ route('admin.orders.show', $order) }}">View in orders admin →</a>
        </aside>
    </div>
@endsection
