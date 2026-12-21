<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\CheckoutService;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Novasemantics\Payngin\Contracts\SupportsRefunds;
use Novasemantics\Payngin\Data\RefundRequest;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Enums\RefundStatus;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Novasemantics\Payngin\Money\Currency;
use Novasemantics\Payngin\Payngin;
use Novasemantics\Payngin\Support\AmountParser;
use Throwable;

class AdminPaymentController extends Controller
{
    public function refresh(Payment $payment, CheckoutService $checkout): JsonResponse
    {
        try {
            $driver = app(Payngin::class)->driver($payment->gateway);
            $result = $driver->lookup((string) $payment->reference_id, $payment->money());
            $checkout->applyResult($payment, $result);
        } catch (PaynginException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not refresh the payment status right now.'], 500);
        }

        return response()->json([
            'data' => $this->paymentResponse($payment),
        ]);
    }

    public function refund(Request $request, Payment $payment, CheckoutService $checkout): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'reason' => ['nullable', 'string', 'max:190'],
        ], [
            'amount.regex' => 'Enter the refund amount in rupees, e.g. 500 or 500.50.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
        }

        try {
            $driver = app(Payngin::class)->driver($payment->gateway);
        } catch (PaynginException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if (! $driver instanceof SupportsRefunds || ! $driver->capabilities()->refunds) {
            return response()->json([
                'message' => 'This gateway does not support API refunds. Process the refund manually and note it.',
            ], 422);
        }

        if ($payment->transaction_id === null || trim($payment->transaction_id) === '') {
            return response()->json(['message' => 'No provider transaction ID yet — re-check status first.'], 422);
        }

        if (! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
            return response()->json(['message' => 'This payment cannot be refunded in its current status.'], 422);
        }

        $data = $validator->validated();

        try {
            $money = AmountParser::toMoney((string) $data['amount'], Currency::NPR);

            if (! $money->isPositive()) {
                return response()->json(['message' => 'Refund amount must be greater than zero.'], 422);
            }

            if ($money->amount() > $payment->refundableAmount()) {
                return response()->json(['message' => 'Refund amount exceeds the refundable balance.'], 422);
            }

            $refundRequest = RefundRequest::make($money);

            if (! empty($data['reason'])) {
                $refundRequest = $refundRequest->reason((string) $data['reason']);
            }

            $result = $driver->refund($payment->transaction_id, $refundRequest);
            $checkout->applyRefundResult($payment, $money, $data['reason'] ?? null, $result);
        } catch (PaynginException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Refund could not be processed right now.'], 500);
        }

        $payload = $this->paymentResponse($payment);

        if ($result->status !== RefundStatus::Completed) {
            return response()->json([
                'message' => 'Refund failed'.($result->failureReason !== null ? ': '.$result->failureReason : '.'),
                'refund' => [
                    'status' => $result->status->value,
                    'failure_reason' => $result->failureReason,
                ],
                'data' => $payload,
            ], 422);
        }

        return response()->json([
            'data' => $payload,
        ], 201);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function paymentResponse(Payment $payment): ?array
    {
        $fresh = $payment->fresh();

        if ($fresh === null) {
            return null;
        }

        $fresh->load('refunds');
        $order = $fresh->order;

        return [
            'payment' => OrderPresenter::payment($fresh, true),
            'order' => OrderPresenter::order($order, false),
        ];
    }
}
