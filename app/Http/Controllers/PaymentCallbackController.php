<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Novasemantics\Payngin\Data\PaymentResult;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Exceptions\InvalidCallbackException;
use Novasemantics\Payngin\Exceptions\InvalidSignatureException;
use Novasemantics\Payngin\Exceptions\PaynginException;
use Novasemantics\Payngin\Exceptions\VerificationTransportException;
use Novasemantics\Payngin\Payngin;
use Throwable;

class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, string $gateway, CheckoutService $checkout, ?Order $order = null): RedirectResponse
    {
        try {
            $driver = app(Payngin::class)->driver($gateway);
        } catch (PaynginException $exception) {
            return $this->fail($order, 'Payment gateway is not available: '.$exception->getMessage());
        }

        $amount = null;
        $connectipsPayment = null;
        $khaltiPayment = null;
        $stripePayment = null;

        if ($gateway === 'connectips') {
            $txnId = $request->query('TXNID');

            if (is_string($txnId) && $txnId !== '') {
                $query = Payment::query()
                    ->where('gateway', 'connectips')
                    ->where('reference_id', $txnId);

                if ($order !== null) {
                    $query->where('order_id', $order->id);
                }

                $connectipsPayment = $query->latest('id')->first();

                if ($connectipsPayment !== null) {
                    $amount = $connectipsPayment->money();
                }
            }
        }

        if ($gateway === 'khalti') {
            $pidx = $request->query('pidx');

            if (is_string($pidx) && $pidx !== '') {
                $query = Payment::query()
                    ->where('gateway', 'khalti')
                    ->where('reference_id', $pidx);

                if ($order !== null) {
                    $query->where('order_id', $order->id);
                }

                $khaltiPayment = $query->latest('id')->first();
            }
        }

        if ($gateway === 'stripe') {
            $sessionId = $request->query('session_id');

            if (is_string($sessionId) && $sessionId !== '') {
                $query = Payment::query()
                    ->where('gateway', 'stripe')
                    ->where('reference_id', $sessionId);

                if ($order !== null) {
                    $query->where('order_id', $order->id);
                }

                $stripePayment = $query->latest('id')->first();
            }
        }

        try {
            $result = $driver->verify($request, $amount);
        } catch (InvalidCallbackException $exception) {
            if (
                $gateway === 'esewa'
                && $order !== null
                && ! $exception instanceof InvalidSignatureException
                && ! $request->filled('data')
            ) {
                return $this->esewaFailureFallback($driver, $order, $checkout, $gateway);
            }

            $this->recordVerificationFailure($checkout, $order, $gateway, $exception->getMessage(), $exception instanceof InvalidSignatureException ? 'invalid_signature' : 'invalid_callback');

            return $this->fail($order, $exception->getMessage());
        } catch (VerificationTransportException $exception) {
            $this->recordVerificationFailure($checkout, $order, $gateway, $exception->getMessage(), 'transport_error');

            return $this->fail($order, "Could not confirm with gateway right now; try 'Check payment status'.");
        } catch (PaynginException $exception) {
            $this->recordVerificationFailure($checkout, $order, $gateway, $exception->getMessage(), 'verification_failed');

            return $this->fail($order, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->fail($order, 'Could not verify the payment callback right now.');
        }

        $payment = $this->resolvePayment($order, $gateway, $result, $connectipsPayment ?? $khaltiPayment ?? $stripePayment);

        if ($payment === null) {
            $this->recordVerificationFailure($checkout, $order, $gateway, 'No matching payment was found for this callback.', 'payment_not_found');

            return $this->fail($order, 'No matching payment was found for this callback.');
        }

        $checkout->applyResult($payment, $result);

        $targetOrder = $order ?? $payment->order;

        if ($targetOrder === null) {
            return redirect()->route('shop.index')->with('success', 'Payment status: '.$result->status->value.'.');
        }

        return redirect()
            ->route('orders.show', $targetOrder)
            ->with('success', 'Payment status: '.$result->status->value.'.');
    }

    private function esewaFailureFallback(mixed $driver, Order $order, CheckoutService $checkout, string $gateway): RedirectResponse
    {
        $payment = $order->payments()
            ->where('gateway', $gateway)
            ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Ambiguous->value])
            ->latest('id')
            ->first();

        if ($payment === null) {
            $this->recordVerificationFailure($checkout, $order, $gateway, 'eSewa returned a failure callback with no data.', 'invalid_callback');

            return $this->fail($order, 'Could not confirm the payment with eSewa. No pending payment was found to check.');
        }

        try {
            $result = $driver->lookup((string) $payment->reference_id, $payment->money());
        } catch (VerificationTransportException $exception) {
            $this->recordVerificationFailure($checkout, $order, $gateway, $exception->getMessage(), 'transport_error');

            return $this->fail($order, "Could not confirm with gateway right now; try 'Check payment status'.");
        } catch (PaynginException $exception) {
            $this->recordVerificationFailure($checkout, $order, $gateway, $exception->getMessage(), 'verification_failed');

            return $this->fail($order, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->fail($order, "Could not confirm with gateway right now; try 'Check payment status'.");
        }

        $checkout->applyResult($payment, $result);

        if ($result->status === PaymentStatus::Paid) {
            return redirect()->route('orders.show', $order)->with('success', 'Payment status: '.$result->status->value.'.');
        }

        if ($result->status->isFailure()) {
            return redirect()->route('orders.show', $order)->with('error', 'Payment status: '.$result->status->value.'.');
        }

        return redirect()->route('orders.show', $order)->with('info', 'Payment status: '.$result->status->value.'.');
    }

    private function resolvePayment(?Order $order, string $gateway, PaymentResult $result, ?Payment $resolved): ?Payment
    {
        if ($resolved !== null) {
            return $resolved;
        }

        if ($gateway === 'khalti' || $gateway === 'stripe') {
            return null;
        }

        $referenceId = $result->referenceId;

        if ($order !== null) {
            $query = $order->payments()->where('gateway', $gateway);

            if ($referenceId !== null && $referenceId !== '') {
                $payment = (clone $query)->where('reference_id', $referenceId)->latest('id')->first();

                if ($payment !== null) {
                    return $payment;
                }
            }

            return (clone $query)
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Ambiguous->value])
                ->latest('id')
                ->first()
                ?? (clone $query)->latest('id')->first();
        }

        if ($referenceId === null || $referenceId === '') {
            return null;
        }

        return Payment::query()->where('gateway', $gateway)->where('reference_id', $referenceId)->latest('id')->first();
    }

    private function recordVerificationFailure(CheckoutService $checkout, ?Order $order, string $gateway, string $reason, string $code): void
    {
        if ($order === null) {
            return;
        }

        $checkout->activity($order, 'payment.verification_failed', 'Payment verification issue: '.$reason, [
            'gateway' => $gateway,
            'reason' => $code,
        ]);
    }

    private function fail(?Order $order, string $message): RedirectResponse
    {
        if ($order !== null) {
            return redirect()->route('orders.show', $order)->with('error', $message);
        }

        return redirect()->route('shop.index')->with('error', $message);
    }
}
