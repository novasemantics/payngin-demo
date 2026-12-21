<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Novasemantics\Payngin\Contracts\SupportsRefunds;
use Novasemantics\Payngin\Payngin;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = Order::query()->with('latestPayment')->latest('id');

        $statusFilter = OrderStatus::tryFrom((string) $request->query('status'));

        if ($statusFilter !== null) {
            $query->where('status', $statusFilter->value);
        }

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $query->where(function ($where) use ($search): void {
                $where->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        $orders = $query->paginate(15)->withQueryString();

        $stats = [
            'orders' => Order::query()->count(),
            'paid' => Order::query()->where('status', OrderStatus::Paid->value)->count(),
            'collected' => (int) Order::query()->whereNotNull('paid_at')->sum('total'),
            'needs_attention' => Order::query()
                ->whereIn('status', [
                    OrderStatus::Pending->value,
                    OrderStatus::Ambiguous->value,
                    OrderStatus::Failed->value,
                ])
                ->count(),
        ];

        $statuses = OrderStatus::cases();

        return view('admin.orders.index', compact('orders', 'stats', 'statuses', 'statusFilter', 'search'));
    }

    public function show(Order $order): View
    {
        $order->load([
            'items',
            'payments' => static fn ($query) => $query->with('refunds')->latest('id'),
            'activities' => static fn ($query) => $query->latest('id'),
        ]);

        $paymentCapabilities = [];
        $payngin = app(Payngin::class);

        foreach ($order->payments as $payment) {
            try {
                $driver = $payngin->driver($payment->gateway);
                $capabilities = $driver->capabilities();

                $paymentCapabilities[$payment->ulid] = [
                    'refunds' => $driver instanceof SupportsRefunds && $capabilities->refunds,
                    'partial_refunds' => $capabilities->partialRefunds,
                    'status_lookup' => $capabilities->statusLookup,
                ];
            } catch (Throwable) {
                $paymentCapabilities[$payment->ulid] = null;
            }
        }

        return view('admin.orders.show', compact('order', 'paymentCapabilities'));
    }
}
