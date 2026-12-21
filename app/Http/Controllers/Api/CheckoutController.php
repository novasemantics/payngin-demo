<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\CheckoutService;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Novasemantics\Payngin\Data\Initiation;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Throwable;

class CheckoutController extends Controller
{
    public function gateways(CheckoutService $checkout): JsonResponse
    {
        return response()->json([
            'data' => array_values($checkout->gatewayCatalog()),
        ]);
    }

    public function store(Request $request, CheckoutService $checkout): JsonResponse
    {
        $available = $checkout->availableGateways();

        if ($available === []) {
            return response()->json([
                'message' => 'No payment gateway is configured yet. Add gateway credentials to .env.',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:5'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'gateway' => ['required', 'string', Rule::in(array_keys($available))],
        ], [
            'gateway.in' => 'That payment gateway is not configured. Pick an available one.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $product = Product::query()->where('active', true)->find($data['product_id']);

        if ($product === null) {
            return response()->json(['message' => 'Product not found.', 'errors' => ['product_id' => ['Product not found.']]], 422);
        }

        $order = $checkout->createOrder(
            $product,
            (int) $data['quantity'],
            trim($data['customer_name']),
            $data['customer_email'] ?? null,
            $data['customer_phone'] ?? null,
        );

        return $this->startPaymentResponse($order, $data['gateway'], $checkout);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json([
            'data' => OrderPresenter::order($order, false),
            'available_gateways' => array_keys(app(CheckoutService::class)->availableGateways()),
        ]);
    }

    public function pay(Request $request, Order $order, CheckoutService $checkout): JsonResponse
    {
        if (! $order->status->isRetryable()) {
            return response()->json(['message' => 'This order can no longer be paid online.'], 422);
        }

        $available = $checkout->availableGateways();

        if ($available === []) {
            return response()->json(['message' => 'No payment gateway is configured yet.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'gateway' => ['required', 'string', Rule::in(array_keys($available))],
        ], [
            'gateway.in' => 'That payment gateway is not configured.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
        }

        return $this->startPaymentResponse($order, (string) $validator->validated()['gateway'], $checkout);
    }

    public function refresh(Order $order, CheckoutService $checkout): JsonResponse
    {
        try {
            $status = $checkout->refreshOrderPayment($order);
        } catch (PaynginException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not check the payment status right now.'], 500);
        }

        if ($status === null) {
            return response()->json(['message' => 'No pending payment to check yet.'], 422);
        }

        return response()->json([
            'data' => OrderPresenter::order($order->fresh(), false),
        ]);
    }

    private function startPaymentResponse(Order $order, string $gateway, CheckoutService $checkout): JsonResponse
    {
        try {
            $initiation = $checkout->startPayment($order, $gateway);
        } catch (PaynginException $exception) {
            return response()->json([
                'message' => 'Payment could not be started: '.$exception->getMessage(),
                'order' => OrderPresenter::order($order->fresh(), false),
            ], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Payment could not be started.',
                'order' => OrderPresenter::order($order->fresh(), false),
            ], 500);
        }

        /** @var Initiation $initiation */
        return response()->json([
            'data' => [
                'order' => OrderPresenter::order($order->fresh(), false),
                'initiation' => $initiation->toArray(),
            ],
        ], 201);
    }
}
