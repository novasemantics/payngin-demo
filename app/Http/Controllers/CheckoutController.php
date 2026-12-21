<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Novasemantics\Payngin\Data\Initiation;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Throwable;

class CheckoutController extends Controller
{
    public function show(Product $product, CheckoutService $checkout): View
    {
        abort_unless($product->active, 404);

        $gateways = $checkout->gatewayCatalog();
        $available = $checkout->availableGateways();
        $defaultGateway = array_key_first($available);
        $prefill = [
            'name' => 'Ram Bahadur',
            'email' => 'ram@example.com',
            'phone' => '9800000000',
        ];

        return view('checkout.show', compact('product', 'gateways', 'available', 'defaultGateway', 'prefill'));
    }

    public function store(Request $request, Product $product, CheckoutService $checkout): RedirectResponse|Initiation
    {
        abort_unless($product->active, 404);

        $available = $checkout->availableGateways();

        if ($available === []) {
            return back()
                ->withInput()
                ->with('error', 'No payment gateway is configured yet. Add gateway credentials to .env.');
        }

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:5'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'gateway' => ['required', 'string', Rule::in(array_keys($available))],
        ], [
            'gateway.in' => 'That payment gateway is not configured. Pick an available one.',
        ]);

        $order = $checkout->createOrder(
            $product,
            (int) $data['quantity'],
            trim($data['customer_name']),
            $data['customer_email'] ?? null,
            $data['customer_phone'] ?? null,
        );

        try {
            return $checkout->startPayment($order, $data['gateway']);
        } catch (PaynginException $exception) {
            return redirect()
                ->route('orders.show', $order)
                ->with('error', 'Payment could not be started: '.$exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('orders.show', $order)
                ->with('error', 'Payment could not be started. Please try again or choose another gateway.');
        }
    }
}
