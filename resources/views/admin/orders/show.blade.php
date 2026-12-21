@extends('layouts.app')

@section('title', 'Order '.$order->order_number.' — Admin')

@section('content')
    <a class="back-link" href="{{ route('admin.orders.index') }}">← All orders</a>

    <div class="page-head">
        <div>
            <span class="eyebrow">Order detail</span>
            <h1><code class="order-no">{{ $order->order_number }}</code></h1>
            <div class="head-badges">
                <span class="badge tone-{{ $order->status->tone() }}">{{ $order->status->label() }}</span>
                <span class="muted small">Placed {{ $order->created_at?->format('M j, Y · g:i A') }}</span>
            </div>
        </div>
        <a class="btn btn-secondary" href="{{ route('orders.show', $order) }}">Customer view ↗</a>
    </div>

    <div class="admin-grid">
        <section class="panel">
            <span class="eyebrow">Items</span>
            <table class="table">
                <thead>
                <tr><th>Item</th><th class="right">Qty</th><th class="right">Line total</th></tr>
                </thead>
                <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>
                            <strong>{{ $item->product_name }}</strong>
                            <div class="muted small">{{ $item->lineMoney()->format() }} · {{ \Novasemantics\Payngin\Money\Money::npr($item->unit_price)->format() }} each</div>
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

            <hr class="rule">

            <div class="meta-grid">
                <div><span class="label">Customer</span><span>{{ $order->customer_name }}</span></div>
                <div><span class="label">Email</span><span>{{ $order->customer_email ?: '—' }}</span></div>
                <div><span class="label">Phone</span><span>{{ $order->customer_phone ?: '—' }}</span></div>
                <div><span class="label">Paid at</span><span>{{ $order->paid_at?->format('M j, Y · g:i A') ?? '—' }}</span></div>
                <div><span class="label">Currency</span><span>{{ $order->currency }}</span></div>
                <div><span class="label">Updated</span><span>{{ $order->updated_at?->format('M j, Y · g:i A') }}</span></div>
            </div>
        </section>

        <section class="panel">
            <span class="eyebrow">Activity timeline</span>
            @forelse ($order->activities as $activity)
                <div class="timeline-item">
                    <span class="timeline-dot"></span>
                    <div>
                        <div class="timeline-message">{{ $activity->message }}</div>
                        <div class="muted small">
                            {{ $activity->created_at?->format('M j, Y · g:i:s A') }} ·
                            <code>{{ $activity->type }}</code>
                        </div>
                    </div>
                </div>
            @empty
                <p class="muted">No activity recorded yet.</p>
            @endforelse
        </section>
    </div>

    <section class="section-head payments-head">
        <div>
            <span class="eyebrow">Demo payment records</span>
            <h2>Payment attempts ({{ $order->payments->count() }})</h2>
        </div>
        <span class="muted small">Newest first · raw request/response payloads from this app's database</span>
    </section>

    @forelse ($order->payments as $payment)
        @php
            $capabilities = $paymentCapabilities[$payment->ulid] ?? null;
            $refundable = $payment->refundableAmount();
            $tone = \App\Support\OrderPresenter::paymentStatusTone($payment->status);
        @endphp

        <article class="payment-card status-border-{{ $tone }}">
            <div class="payment-card-head">
                <div class="payment-card-title">
                    <span class="gateway-pill gateway-pill-lg">
                        <span class="dot" style="background: {{ config("gateways.{$payment->gateway}.color", '#64748b') }}"></span>
                        {{ config("gateways.{$payment->gateway}.label", ucfirst($payment->gateway)) }}
                    </span>
                    <strong class="payment-amount">{{ $payment->money()->format() }}</strong>
                    <span class="badge tone-{{ $tone }}">{{ \App\Support\OrderPresenter::paymentStatusLabel($payment->status) }}</span>
                </div>
                <div class="payment-card-actions">
                    @if (\App\Support\OrderPresenter::paymentStatusIsLookup($payment->status))
                        <form method="POST" action="{{ route('admin.payments.refresh', [$order, $payment]) }}">
                            @csrf
                            <button class="btn btn-secondary btn-sm" type="submit">Re-check status</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="kv-grid">
                <div><span class="label">Payment ULID</span><code>{{ $payment->ulid }}</code></div>
                <div><span class="label">Reference</span><code>{{ $payment->reference }}</code></div>
                <div><span class="label">Gateway reference</span><code>{{ $payment->gateway_reference ?: '—' }}</code></div>
                <div><span class="label">Transaction ID</span><code>{{ $payment->transaction_id ?: '—' }}</code></div>
                <div><span class="label">Gateway status</span><code>{{ $payment->gateway_status ?: '—' }}</code></div>
                <div><span class="label">Failure reason</span><span>{{ $payment->failure_reason ?: '—' }}</span></div>
                <div><span class="label">Created</span><span>{{ $payment->created_at?->format('M j, Y · g:i:s A') ?? '—' }}</span></div>
                <div><span class="label">Refunded</span><span>{{ $payment->refundedMoney()->format() }}</span></div>
                <div><span class="label">Refundable now</span><span>{{ \Novasemantics\Payngin\Money\Money::npr($refundable)->format() }}</span></div>
            </div>

            @if ($payment->refunds->isNotEmpty())
                <div class="sub-card">
                    <span class="eyebrow">Refunds</span>
                    <table class="table table-compact">
                        <thead>
                        <tr><th>Refund</th><th class="right">Amount</th><th>Status</th><th>Reason</th><th>Transaction ID</th><th>Gateway status</th><th>Created</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($payment->refunds as $refund)
                            @php($refundTone = match ($refund->status) {
                                \Novasemantics\Payngin\Enums\RefundStatus::Completed => 'success',
                                \Novasemantics\Payngin\Enums\RefundStatus::Failed => 'danger',
                            })
                            <tr>
                                <td><code>{{ $refund->ulid }}</code></td>
                                <td class="right">{{ $refund->money()->format() }}</td>
                                <td>
                                    <span class="badge badge-sm tone-{{ $refundTone }}">{{ ucfirst($refund->status->value) }}</span>
                                    @if ($refund->failure_reason)
                                        <div class="muted small">{{ $refund->failure_reason }}</div>
                                    @endif
                                </td>
                                <td>{{ $refund->reason ?: '—' }}</td>
                                <td><code>{{ $refund->transaction_id ?: '—' }}</code></td>
                                <td><code>{{ $refund->gateway_status ?: '—' }}</code></td>
                                <td class="nowrap">{{ $refund->created_at?->format('M j, g:i A') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="payment-card-foot">
                @if (\App\Support\OrderPresenter::paymentStatusIsRefundable($payment->status))
                    @if ($capabilities === null)
                        <p class="muted small">Gateway is not configured in this environment — refunds and lookups are unavailable.</p>
                    @elseif (! $capabilities['refunds'])
                        <p class="muted small">This gateway has no refund API. Process refunds manually through the provider and keep a record.</p>
                    @elseif ($refundable <= 0)
                        <p class="muted small">No refundable balance remains.</p>
                    @elseif (! $payment->transaction_id)
                        <p class="muted small">Re-check the payment status first to record the provider transaction ID before refunding.</p>
                    @else
                        <form method="POST" action="{{ route('admin.payments.refund', [$order, $payment]) }}" class="refund-form">
                            @csrf
                            <label class="field field-small">
                                <span>Refund amount (NPR)</span>
                                <input type="text" name="amount" value="{{ old('amount', \Novasemantics\Payngin\Money\Money::npr($refundable)->toDecimalString()) }}" inputmode="decimal" required>
                            </label>
                            <label class="field">
                                <span>Reason <small>optional</small></span>
                                <input type="text" name="reason" value="{{ old('reason') }}" maxlength="190" placeholder="Customer request">
                            </label>
                            <div class="refund-actions">
                                <button class="btn btn-primary" type="submit">Refund</button>
                            </div>
                        </form>
                    @endif
                @elseif ($payment->status->isFailure())
                    <p class="muted small">Failed attempt — start a new payment from the customer view if the order is still open.</p>
                @elseif ($payment->status->isPending())
                    <p class="muted small">Awaiting confirmation — use “Re-check status” to query the gateway.</p>
                @endif

                <details class="raw">
                    <summary>Raw payloads</summary>
                    <div class="raw-grid">
                        <div>
                            <h4>Request payload</h4>
                            <pre>{{ $payment->request_payload !== null ? json_encode($payment->request_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '—' }}</pre>
                        </div>
                        <div>
                            <h4>Response payload</h4>
                            <pre>{{ $payment->response_payload !== null ? json_encode($payment->response_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '—' }}</pre>
                        </div>
                    </div>
                </details>
            </div>
        </article>
    @empty
        <div class="panel empty-state">
            <strong>No payment attempts yet.</strong>
            <p class="muted">Payments are created when checkout starts.</p>
        </div>
    @endforelse
@endsection
