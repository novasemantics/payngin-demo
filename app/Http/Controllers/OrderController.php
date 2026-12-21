<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Novasemantics\Payngin\Data\Initiation;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Throwable;

class OrderController extends Controller
{
    public function show(Order $order, CheckoutService $checkout): View
    {
        $order->load([
            'items',
            'payments' => static fn ($query) => $query->with('refunds')->latest('id'),
            'activities' => static fn ($query) => $query->latest('id'),
        ]);

        $gateways = $checkout->gatewayCatalog();
        $available = $checkout->availableGateways();

        return view('orders.show', compact('order', 'gateways', 'available'));
    }

    public function refresh(Order $order, CheckoutService $checkout): RedirectResponse
    {
        try {
            $status = $checkout->refreshOrderPayment($order);

            if ($status === null) {
                return back()->with('info', 'No pending payment to check yet.');
            }

            return back()->with('success', "Payment status checked: {$status}.");
        } catch (PaynginException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Could not check the payment status right now.');
        }
    }

    public function retry(Request $request, Order $order, CheckoutService $checkout): RedirectResponse|Initiation
    {
        if (! $order->status->isRetryable()) {
            return back()->with('error', 'This order can no longer be paid online.');
        }

        $available = $checkout->availableGateways();

        if ($available === []) {
            return back()->with('error', 'No payment gateway is configured yet.');
        }

        $data = $request->validate([
            'gateway' => ['required', 'string', Rule::in(array_keys($available))],
        ], [
            'gateway.in' => 'That payment gateway is not configured.',
        ]);

        try {
            return $checkout->startPayment($order, $data['gateway']);
        } catch (PaynginException $exception) {
            return back()->with('error', 'Payment could not be started: '.$exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Payment could not be started. Please try again.');
        }
    }
}
