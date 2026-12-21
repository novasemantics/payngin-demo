<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\CheckoutService;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Tests\Concerns\ConfiguresPayngin;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use ConfiguresPayngin;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        $this->configureTestGateways();
    }

    public function test_api_lists_products_and_gateways(): void
    {
        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.name', 'Himalayan Momo Box')
            ->assertJsonPath('data.0.price', 65000)
            ->assertJsonPath('data.0.price_formatted', 'NPR 650.00');

        $this->getJson('/api/gateways')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.key', 'esewa')
            ->assertJsonPath('data.0.available', true)
            ->assertJsonPath('data.1.key', 'khalti')
            ->assertJsonPath('data.1.available', true)
            ->assertJsonPath('data.1.capabilities.refunds', true)
            ->assertJsonPath('data.1.capabilities.partial_refunds', true)
            ->assertJsonPath('data.1.capabilities.status_lookup', true)
            ->assertJsonPath('data.2.key', 'fonepay')
            ->assertJsonPath('data.2.available', false)
            ->assertJsonPath('data.3.available', false)
            ->assertJsonPath('data.4.key', 'stripe')
            ->assertJsonPath('data.4.available', true)
            ->assertJsonPath('data.4.capabilities.refunds', true);
    }

    public function test_api_checkout_creates_order_and_returns_initiation_for_khalti_and_esewa(): void
    {
        $product = $this->momo();

        $this->fakeKhaltiInitiation();

        $khalti = $this->postJson('/api/orders', [
            'product_id' => $product->id,
            'quantity' => 2,
            'customer_name' => 'Ram Bahadur',
            'customer_email' => 'ram@example.com',
            'customer_phone' => '9800000000',
            'gateway' => 'khalti',
        ]);

        $khalti->assertCreated()
            ->assertJsonPath('data.order.status', 'pending')
            ->assertJsonPath('data.order.total', 130000)
            ->assertJsonPath('data.order.total_formatted', 'NPR 1,300.00')
            ->assertJsonPath('data.initiation.type', 'redirect')
            ->assertJsonPath('data.initiation.url', 'https://test-pay.khalti.test/?pidx=PIDX_DEMO_1');

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->assertSame($order->order_number, $khalti->json('data.order.order_number'));
        $this->assertSame('khalti', $payment->gateway);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame($order->id, $payment->order_id);
        $this->assertSame('PIDX_DEMO_1', $payment->reference_id);
        $this->assertIsArray($payment->request_payload);

        $esewa = $this->postJson('/api/orders', [
            'product_id' => $product->id,
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'gateway' => 'esewa',
        ]);

        $esewa->assertCreated()
            ->assertJsonPath('data.initiation.type', 'form_post')
            ->assertJsonPath('data.initiation.url', 'https://rc-epay.esewa.com.np/api/epay/main/v2/form');

        $this->assertIsArray($esewa->json('data.initiation.fields'));
        $this->assertSame('650.00', $esewa->json('data.initiation.fields.total_amount'));
        $this->assertSame('EPAYTEST', $esewa->json('data.initiation.fields.product_code'));

        $this->fakeStripeInitiation();

        $stripe = $this->postJson('/api/orders', [
            'product_id' => $product->id,
            'quantity' => 1,
            'customer_name' => 'Stripe Buyer',
            'customer_email' => 'stripe@example.com',
            'gateway' => 'stripe',
        ]);

        $stripe->assertCreated()
            ->assertJsonPath('data.initiation.type', 'redirect')
            ->assertJsonPath('data.initiation.reference_id', 'cs_test_demo')
            ->assertJsonPath('data.initiation.url', 'https://checkout.stripe.test/c/pay/cs_test_demo');
    }

    public function test_api_validation_errors_and_unconfigured_gateway(): void
    {
        $product = $this->momo();

        $this->postJson('/api/orders', [
            'product_id' => $product->id,
            'quantity' => 99,
            'customer_name' => '',
            'gateway' => 'connectips',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['quantity', 'customer_name', 'gateway']);

        // fonepay is disabled in tests, even though it exists in the catalog
        $this->postJson('/api/orders', [
            'product_id' => $product->id,
            'quantity' => 1,
            'customer_name' => 'Test',
            'gateway' => 'fonepay',
        ])->assertStatus(422)->assertJsonValidationErrors('gateway');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_api_order_status_refresh_and_retry_flow(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $this->fakeKhaltiInitiation();
        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Hari Thapa');
        $service->startPayment($order, 'khalti');
        $payment = Payment::query()->sole();

        $this->getJson("/api/orders/{$order->order_number}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.latest_payment.gateway', 'khalti')
            ->assertJsonPath('data.latest_payment.status', 'pending')
            ->assertJsonPath('data.latest_payment.reference_id', $payment->reference_id)
            ->assertJsonPath('available_gateways', ['khalti', 'stripe']);

        $this->fakeKhaltiLookup(['total_amount' => 65000]);

        $this->postJson("/api/orders/{$order->order_number}/refresh")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.latest_payment.status', 'paid')
            ->assertJsonPath('data.latest_payment.transaction_id', 'TXN_DEMO_1')
            ->assertJsonPath('data.latest_payment.amount_formatted', 'NPR 650.00');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);

        // Paid orders cannot be retried.
        $this->postJson("/api/orders/{$order->order_number}/pay", ['gateway' => 'khalti'])
            ->assertStatus(422);
    }

    public function test_api_failed_order_can_start_a_new_payment_attempt(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Gita Karki');

        Payment::query()->create([
            'order_id' => $order->id,
            'ulid' => (string) Str::ulid(),
            'gateway' => 'khalti',
            'reference_id' => $order->order_number.'-OLD1',
            'amount' => $order->total,
            'currency' => 'NPR',
            'status' => PaymentStatus::Failed,
        ]);
        $order->update(['status' => OrderStatus::Failed]);

        $this->fakeKhaltiInitiation('PIDX_API_RETRY', 'https://test-pay.khalti.test/?pidx=PIDX_API_RETRY');

        $this->postJson("/api/orders/{$order->order_number}/pay", ['gateway' => 'khalti'])
            ->assertCreated()
            ->assertJsonPath('data.order.status', 'pending')
            ->assertJsonPath('data.initiation.type', 'redirect')
            ->assertJsonPath('data.initiation.url', 'https://test-pay.khalti.test/?pidx=PIDX_API_RETRY');

        $this->assertSame(2, $order->payments()->count());
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame('PIDX_API_RETRY', $order->payments()->latest('id')->first()->reference_id);
    }

    public function test_api_admin_orders_refresh_and_refund(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $this->fakeKhaltiInitiation();
        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Ram Bahadur', 'ram@example.com');
        $service->startPayment($order, 'khalti');
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup(['total_amount' => 65000]);

        $this->postJson("/api/admin/payments/{$payment->ulid}/refresh")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.order.status', 'paid');

        $order->refresh();
        $payment->refresh();

        $this->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonPath('data.0.order_number', $order->order_number)
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/admin/orders?status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/admin/orders/{$order->order_number}")
            ->assertOk()
            ->assertJsonPath('data.order_number', $order->order_number)
            ->assertJsonPath('data.payments.0.reference_id', 'PIDX_DEMO_1')
            ->assertJsonPath('data.payments.0.transaction_id', 'TXN_DEMO_1')
            ->assertJsonStructure(['data' => ['activities', 'payments' => [['request_payload', 'response_payload', 'refunds']]]]);

        $this->fakeKhaltiRefund();

        $this->postJson("/api/admin/payments/{$payment->ulid}/refund", [
            'amount' => '100.00',
            'reason' => 'API refund',
        ])->assertCreated()
            ->assertJsonPath('data.payment.status', 'partially_refunded')
            ->assertJsonPath('data.payment.refunded_amount', 10000)
            ->assertJsonPath('data.order.status', 'partially_refunded');

        $this->assertSame(1, Refund::query()->count());

        $this->postJson("/api/admin/payments/{$payment->ulid}/refund", [
            'amount' => 'not-a-number',
        ])->assertStatus(422)->assertJsonValidationErrors('amount');

        $this->postJson("/api/admin/payments/{$payment->ulid}/refund", [
            'amount' => '99999.00',
        ])->assertStatus(422);

        $this->assertSame(1, Refund::query()->count());
    }

    public function test_api_admin_refund_returns_422_without_transaction_id(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Hari Thapa');
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'ulid' => (string) Str::ulid(),
            'gateway' => 'khalti',
            'reference_id' => $order->order_number.'-PAID',
            'amount' => $order->total,
            'currency' => 'NPR',
            'status' => PaymentStatus::Paid,
        ]);

        $this->postJson("/api/admin/payments/{$payment->ulid}/refund", [
            'amount' => '100.00',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'No provider transaction ID yet — re-check status first.');
    }
}
