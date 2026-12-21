<?php

namespace Tests\Concerns;

use App\Models\Product;
use Illuminate\Support\Facades\Http;
use Novasemantics\Payngin\Payngin;

trait ConfiguresPayngin
{
    protected function configureGateway(string $name, array $config = []): void
    {
        config()->set("payngin.drivers.{$name}", array_merge(match ($name) {
            'esewa' => [
                'environment' => 'sandbox',
                'product_code' => 'EPAYTEST',
                'secret_key' => '8gBm/:&EnhH.1/q',
            ],
            'khalti' => [
                'environment' => 'sandbox',
                'secret_key' => 'khalti-test-secret',
                'website_url' => 'https://payngin-demo.test',
            ],
            'fonepay' => [
                'environment' => 'sandbox',
                'merchant_code' => 'NBQM',
                'secret_key' => 'a7e3512f5032480a83137793cb2021dc',
            ],
            'stripe' => [
                'secret_key' => 'sk_test_demo',
            ],
            default => [],
        }, $config));

        app(Payngin::class)->forgetDrivers();
    }

    protected function disableGateway(string $name): void
    {
        config()->set("payngin.drivers.{$name}", []);
        app(Payngin::class)->forgetDrivers();
    }

    /**
     * Deterministic gateway set: eSewa + Khalti + Stripe.
     */
    protected function configureTestGateways(): void
    {
        $this->configureGateway('esewa');
        $this->configureGateway('khalti');
        $this->configureGateway('stripe');
        $this->disableGateway('fonepay');
        $this->disableGateway('connectips');
    }

    protected function fakeKhaltiInitiation(string $pidx = 'PIDX_DEMO_1', string $paymentUrl = 'https://test-pay.khalti.test/?pidx=PIDX_DEMO_1'): void
    {
        Http::fake([
            'https://dev.khalti.com/api/v2/epayment/initiate/' => Http::response([
                'pidx' => $pidx,
                'payment_url' => $paymentUrl,
                'expires_at' => now()->addHour()->toIso8601String(),
                'expires_in' => 3600,
            ]),
        ]);
    }

    protected function fakeKhaltiLookup(array $overrides = []): void
    {
        Http::fake([
            'https://dev.khalti.com/api/v2/epayment/lookup/' => Http::response(array_merge([
                'pidx' => 'PIDX_DEMO_1',
                'total_amount' => 65000,
                'status' => 'Completed',
                'transaction_id' => 'TXN_DEMO_1',
                'fee' => 0,
                'refunded' => false,
            ], $overrides)),
        ]);
    }

    protected function fakeKhaltiRefund(string $transactionId = 'TXN_DEMO_1', string $detail = 'Transaction refund successful.'): void
    {
        Http::fake([
            "https://dev.khalti.com/api/merchant-transaction/{$transactionId}/refund/" => Http::response([
                'detail' => $detail,
            ]),
        ]);
    }

    protected function fakeStripeInitiation(string $sessionId = 'cs_test_demo', string $url = 'https://checkout.stripe.test/c/pay/cs_test_demo'): void
    {
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => $sessionId,
                'object' => 'checkout.session',
                'status' => 'open',
                'payment_status' => 'unpaid',
                'amount_total' => 65000,
                'currency' => 'npr',
                'url' => $url,
                'payment_intent' => null,
                'metadata' => [],
            ]),
        ]);
    }

    protected function fakeStripeSession(array $overrides = []): void
    {
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/*' => Http::response(array_merge([
                'id' => 'cs_test_demo',
                'object' => 'checkout.session',
                'status' => 'complete',
                'payment_status' => 'paid',
                'amount_total' => 65000,
                'currency' => 'npr',
                'payment_intent' => 'pi_test_demo',
                'metadata' => [],
            ], $overrides)),
        ]);
    }

    protected function momo(): Product
    {
        return Product::query()->where('slug', 'himalayan-momo-box')->firstOrFail();
    }
}
