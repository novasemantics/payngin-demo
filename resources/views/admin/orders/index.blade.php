@extends('layouts.app')

@section('title', 'Orders admin — Payngin Demo')

@section('content')
    <div class="page-head">
        <div>
            <span class="eyebrow">Back office · no auth</span>
            <h1>Orders</h1>
            <p class="muted">Every order with its latest Payngin payment attempt and status.</p>
        </div>
        <a class="btn btn-secondary" href="{{ route('shop.index') }}">+ New test order</a>
    </div>

    <section class="stats-grid">
        <div class="stat-card">
            <span class="eyebrow">Orders</span>
            <strong>{{ number_format($stats['orders']) }}</strong>
            <small>all time</small>
        </div>
        <div class="stat-card">
            <span class="eyebrow">Paid</span>
            <strong>{{ number_format($stats['paid']) }}</strong>
            <small>settled orders</small>
        </div>
        <div class="stat-card stat-accent">
            <span class="eyebrow">Collected (gross)</span>
            <strong>{{ \Novasemantics\Payngin\Money\Money::npr($stats['collected'])->format() }}</strong>
            <small>orders that reached paid</small>
        </div>
        <div class="stat-card">
            <span class="eyebrow">Needs attention</span>
            <strong>{{ number_format($stats['needs_attention']) }}</strong>
            <small>pending / review / failed</small>
        </div>
    </section>

    <form method="GET" action="{{ route('admin.orders.index') }}" class="filter-bar panel">
        <label class="field">
            <span>Search</span>
            <input type="search" name="q" value="{{ $search }}" placeholder="Order number, customer name or email">
        </label>
        <label class="field field-small">
            <span>Status</span>
            <select name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $statusOption)
                    <option value="{{ $statusOption->value }}" @selected($statusFilter === $statusOption)>{{ $statusOption->label() }}</option>
                @endforeach
            </select>
        </label>
        <div class="filter-actions">
            <button class="btn btn-primary" type="submit">Filter</button>
            @if ($search !== '' || $statusFilter !== null)
                <a class="btn btn-ghost" href="{{ route('admin.orders.index') }}">Reset</a>
            @endif
        </div>
    </form>

    <section class="panel table-panel">
        @if ($orders->isEmpty())
            <div class="empty-state">
                <strong>No orders found.</strong>
                <p class="muted">Place a test order from the storefront and it will show up here.</p>
                <a class="btn btn-primary" href="{{ route('shop.index') }}">Go to shop</a>
            </div>
        @else
            <div class="table-scroll">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Order</th>
                        <th>Placed</th>
                        <th>Customer</th>
                        <th class="right">Total</th>
                        <th>Order status</th>
                        <th>Latest payment</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        @php($latest = $order->latestPayment)
                        <tr>
                            <td><code class="order-no">{{ $order->order_number }}</code></td>
                            <td class="nowrap">{{ $order->created_at?->format('M j, g:i A') }}</td>
                            <td>
                                {{ $order->customer_name }}
                                @if ($order->customer_email)
                                    <div class="muted small">{{ $order->customer_email }}</div>
                                @endif
                            </td>
                            <td class="right nowrap"><strong>{{ $order->money()->format() }}</strong></td>
                            <td><span class="badge tone-{{ $order->status->tone() }}">{{ $order->status->label() }}</span></td>
                            <td>
                                @if ($latest)
                                    <div class="gateway-pill">
                                        <span class="dot" style="background: {{ config("gateways.{$latest->gateway}.color", '#64748b') }}"></span>
                                        {{ config("gateways.{$latest->gateway}.label", ucfirst($latest->gateway)) }}
                                    </div>
                                    <span class="badge badge-sm tone-{{ \App\Support\OrderPresenter::paymentStatusTone($latest->status) }}">
                                        {{ \App\Support\OrderPresenter::paymentStatusLabel($latest->status) }}
                                    </span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td class="right"><a class="link-arrow" href="{{ route('admin.orders.show', $order) }}">Open →</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="table-foot">
                <span class="muted small">Showing {{ $orders->firstItem() }}–{{ $orders->lastItem() }} of {{ $orders->total() }}</span>
                @include('partials.pagination', ['paginator' => $orders])
            </div>
        @endif
    </section>
@endsection
