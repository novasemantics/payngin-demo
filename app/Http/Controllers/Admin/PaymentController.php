<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\CheckoutService;
use App\Support\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Novasemantics\Payngin\Contracts\SupportsRefunds;
use Novasemantics\Payngin\Data\RefundRequest;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Enums\RefundStatus;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Novasemantics\Payngin\Money\Currency;
use Novasemantics\Payngin\Payngin;
use Novasemantics\Payngin\Support\AmountParser;
use Throwable;

class PaymentController extends Controller
{
    public function refresh(Order $order, Payment $payment, CheckoutService $checkout): RedirectResponse
    {
        $this->ensureBelongs($order, $payment);

        try {
            $driver = app(Payngin::class)->driver($payment->gateway);
            $result = $driver->lookup((string) $payment->reference_id, $payment->money());
            $checkout->applyResult($payment, $result);

            return back()->with('success', 'Payment status refreshed: '.OrderPresenter::paymentStatusLabel($payment->fresh()?->status ?? $payment->status).'.');
        } catch (PaynginException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Could not refresh the payment status right now.');
        }
    }

    public function refund(Request $request, Order $order, Payment $payment, CheckoutService $checkout): RedirectResponse
    {
        $this->ensureBelongs($order, $payment);

        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'reason' => ['nullable', 'string', 'max:190'],
        ], [
            'amount.regex' => 'Enter the refund amount in rupees, e.g. 500 or 500.50.',
        ]);

        try {
            $driver = app(Payngin::class)->driver($payment->gateway);
        } catch (PaynginException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        if (! $driver instanceof SupportsRefunds || ! $driver->capabilities()->refunds) {
            return back()->with('error', 'This gateway does not support API refunds. Process the refund manually and note it.');
        }

        if ($payment->transaction_id === null || trim($payment->transaction_id) === '') {
            return back()->withInput()->with('error', 'No provider transaction ID yet — re-check status first.');
        }

        if (! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
            return back()->with('error', 'This payment cannot be refunded in its current status.');
        }

        try {
            $money = AmountParser::toMoney((string) $data['amount'], Currency::NPR);

            if (! $money->isPositive()) {
                return back()->withInput()->with('error', 'Refund amount must be greater than zero.');
            }

            if ($money->amount() > $payment->refundableAmount()) {
                return back()->withInput()->with('error', 'Refund amount exceeds the refundable balance.');
            }

            $refundRequest = RefundRequest::make($money);

            if (! empty($data['reason'])) {
                $refundRequest = $refundRequest->reason((string) $data['reason']);
            }

            $result = $driver->refund($payment->transaction_id, $refundRequest);
            $checkout->applyRefundResult($payment, $money, $data['reason'] ?? null, $result);

            if ($result->status === RefundStatus::Completed) {
                return back()->with('success', 'Refund completed. Payment is now '.OrderPresenter::paymentStatusLabel($payment->fresh()?->status ?? $payment->status).'.');
            }

            return back()->withInput()->with('error', 'Refund failed'.($result->failureReason !== null ? ': '.$result->failureReason : '.'));
        } catch (PaynginException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Refund could not be processed right now.');
        }
    }

    private function ensureBelongs(Order $order, Payment $payment): void
    {
        abort_unless((int) $payment->order_id === (int) $order->id, 404);
    }
}
