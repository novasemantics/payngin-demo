<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Order::query()->with('latestPayment')->latest('id');

        $status = OrderStatus::tryFrom((string) $request->query('status'));

        if ($status !== null) {
            $query->where('status', $status->value);
        }

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $query->where(function ($where) use ($search): void {
                $where->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        $orders = $query->paginate(20)->withQueryString();

        return response()->json([
            'data' => $orders->getCollection()->map(static fn (Order $order): array => OrderPresenter::order($order, false))->values()->all(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json([
            'data' => OrderPresenter::order($order, true),
        ]);
    }
}
