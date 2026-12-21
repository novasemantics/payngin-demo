<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\CheckoutService;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Money\Money;
use Tests\Concerns\ConfiguresPayngin;
use Tests\TestCase;

class CheckoutWebTest extends TestCase
{
    use ConfiguresPayngin;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        $this->configureTestGateways();
    }

    public function test_shop_lists_products_and_gateway_availability(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Himalayan Momo Box')
            ->assertSee('Ilam Gold Tea')
            ->assertSee('eSewa')
            ->assertSee('Khalti')
            ->assertSee('Stripe')
            ->assertSee('not configured');
    }

    public function test_checkout_page_renders_product_gateways_and_capabilities(): void
    {
        $this->get(route('checkout.show', $this->momo()))
            ->assertOk()
            ->assertSee('Himalayan Momo Box')
            ->assertSee('Pay NPR 650.00')
            ->assertSee('Refunds (full + partial)')
            ->assertSee('Status lookup')
            ->assertSee('CREDITOR.pfx')
            ->assertSee('value="Ram Bahadur"', false)
            ->assertSee('value="ram@example.com"', false)
            ->assertSee('value="9800000000"', false);
    }

    public function test_esewa_checkout_creates_order_and_returns_auto_submitting_form(): void
    {
        $response = $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 2,
            'customer_name' => 'Ram Bahadur',
            'customer_email' => 'ram@example.com',
            'customer_phone' => '9800000000',
            'gateway' => 'esewa',
        ]);

        $response->assertOk();
        $response->assertSee('https://rc-epay.esewa.com.np/api/epay/main/v2/form');
        $response->assertSee('name="total_amount" value="1300.00"', false);
        $response->assertSee('name="product_code" value="EPAYTEST"', false);

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->assertSame('ORD-', substr($order->order_number, 0, 4));
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(130000, $order->total);
        $this->assertNull($order->paid_at);

        $item = OrderItem::query()->sole();
        $this->assertSame(2, $item->quantity);
        $this->assertSame(65000, $item->unit_price);
        $this->assertSame(130000, $item->line_total);

        $this->assertSame($order->id, $payment->order_id);
        $this->assertSame('esewa', $payment->gateway);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(130000, $payment->amount);
        $this->assertSame('NPR', $payment->currency);
        $this->assertSame(16, strlen($payment->reference_id));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{16}$/', $payment->reference_id);
        $this->assertNull($payment->transaction_id);
        $this->assertSame('form_post', $payment->request_payload['type'] ?? null);
        $this->assertSame('https://rc-epay.esewa.com.np/api/epay/main/v2/form', $payment->request_payload['url'] ?? null);
        $this->assertTrue($payment->order->is($order));

        $response->assertSee('name="transaction_uuid" value="'.$payment->reference_id.'"', false);

        $this->assertSame(1, OrderActivity::query()->where('type', 'order.created')->count());
        $this->assertSame(1, OrderActivity::query()->where('type', 'payment.initiated')->count());
    }

    public function test_khalti_checkout_redirects_and_callback_marks_order_paid(): void
    {
        $this->fakeKhaltiInitiation();

        $response = $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'customer_email' => 'sita@example.com',
            'customer_phone' => '9800000001',
            'gateway' => 'khalti',
        ]);

        $response->assertRedirect('https://test-pay.khalti.test/?pidx=PIDX_DEMO_1');

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();
        $this->assertSame('PIDX_DEMO_1', $payment->reference_id);
        $this->assertSame('redirect', $payment->request_payload['type'] ?? null);
        $this->assertSame(OrderStatus::Pending, $order->status);

        $this->fakeKhaltiLookup(['total_amount' => 65000]);

        $callback = $this->get(route('payments.callback', [
            'gateway' => 'khalti',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'pidx' => 'PIDX_DEMO_1',
            'purchase_order_id' => 'IGNORED-MERCHANT-REF',
            'status' => 'Completed',
            'transaction_id' => 'TXN_DEMO_1',
        ]));

        $callback->assertRedirect(route('orders.show', $order));
        $callback->assertSessionHas('success');

        $order->refresh();
        $payment->refresh();

        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('Completed', $payment->gateway_status);
        $this->assertSame('TXN_DEMO_1', $payment->transaction_id);
        $this->assertSame('Completed', $payment->response_payload['status'] ?? null);

        $this->assertTrue(OrderActivity::query()->where('type', 'payment.completed')->exists());
        $this->assertTrue(OrderActivity::query()->where('type', 'payment.status')->where('message', 'like', '%paid%')->exists());

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Paid')
            ->assertSee('PIDX_DEMO_1')
            ->assertSee('TXN_DEMO_1')
            ->assertSee($payment->reference_id);
    }

    public function test_repeated_khalti_callback_does_not_duplicate_completion_activity(): void
    {
        $this->fakeKhaltiInitiation();

        $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'gateway' => 'khalti',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup(['total_amount' => 65000]);

        $callbackUrl = route('payments.callback', [
            'gateway' => 'khalti',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'pidx' => 'PIDX_DEMO_1',
            'purchase_order_id' => 'IGNORED-MERCHANT-REF',
            'status' => 'Completed',
            'transaction_id' => 'TXN_DEMO_1',
        ]);

        $this->get($callbackUrl)->assertRedirect(route('orders.show', $order));
        $paidAt = $order->fresh()->paid_at;

        $this->get($callbackUrl)->assertRedirect(route('orders.show', $order));

        $this->assertSame(1, OrderActivity::query()->where('type', 'payment.completed')->count());
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertTrue($paidAt->equalTo($order->fresh()->paid_at));
    }

    public function test_khalti_callback_invalid_data_redirects_with_error_and_records_activity(): void
    {
        $this->fakeKhaltiInitiation();

        $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'gateway' => 'khalti',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->get(route('payments.callback', [
            'gateway' => 'khalti',
            'order' => $order->order_number,
        ]))->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertTrue(OrderActivity::query()->where('type', 'payment.verification_failed')->exists());
    }

    public function test_khalti_callback_rejects_a_pidx_not_bound_to_the_payment(): void
    {
        $this->fakeKhaltiInitiation();

        $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'gateway' => 'khalti',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup([
            'pidx' => 'OTHER_PIDX',
            'total_amount' => 65000,
            'status' => 'Completed',
        ]);

        $this->get(route('payments.callback', [
            'gateway' => 'khalti',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'pidx' => 'OTHER_PIDX',
            'purchase_order_id' => 'IGNORED-MERCHANT-REF',
            'status' => 'Completed',
        ]))->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
        $this->assertTrue(OrderActivity::query()->where('type', 'payment.verification_failed')->exists());
    }

    public function test_khalti_lookup_with_a_mismatched_amount_is_not_marked_paid(): void
    {
        $this->fakeKhaltiInitiation();

        $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'gateway' => 'khalti',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup(['total_amount' => 64000]);

        $this->get(route('payments.callback', [
            'gateway' => 'khalti',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'pidx' => 'PIDX_DEMO_1',
            'purchase_order_id' => 'IGNORED-MERCHANT-REF',
            'status' => 'Completed',
        ]))->assertRedirect(route('orders.show', $order));

        $this->assertSame(PaymentStatus::Ambiguous, $payment->fresh()->status);
        $this->assertSame('amount_mismatch', $payment->fresh()->failure_reason);
        $this->assertSame(OrderStatus::Ambiguous, $order->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_stripe_checkout_redirects_and_callback_marks_order_paid(): void
    {
        $this->fakeStripeInitiation();

        $response = $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'customer_email' => 'sita@example.com',
            'customer_phone' => '9800000001',
            'gateway' => 'stripe',
        ]);

        $response->assertRedirect('https://checkout.stripe.test/c/pay/cs_test_demo');

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();
        $this->assertSame('cs_test_demo', $payment->reference_id);
        $this->assertSame('redirect', $payment->request_payload['type'] ?? null);
        $this->assertSame(OrderStatus::Pending, $order->status);

        $this->fakeStripeSession([
            'id' => 'cs_test_demo',
            'amount_total' => 65000,
            'currency' => 'npr',
            'payment_intent' => 'pi_test_demo',
        ]);

        $this->get(route('payments.callback', [
            'gateway' => 'stripe',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'session_id' => 'cs_test_demo',
        ]))->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success');

        $order->refresh();
        $payment->refresh();

        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('pi_test_demo', $payment->transaction_id);
        $this->assertEquals(Money::npr(65000), $payment->money());
    }

    public function test_stripe_callback_rejects_a_session_id_not_bound_to_the_payment(): void
    {
        $this->fakeStripeInitiation();

        $this->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Sita Sharma',
            'gateway' => 'stripe',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $payment = Payment::query()->sole();

        $this->fakeStripeSession([
            'id' => 'cs_other',
            'payment_intent' => 'pi_other',
        ]);

        $this->get(route('payments.callback', [
            'gateway' => 'stripe',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'session_id' => 'cs_other',
        ]))->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertTrue(OrderActivity::query()->where('type', 'payment.verification_failed')->exists());
    }

    public function test_checkout_rejects_unconfigured_gateway(): void
    {
        $response = $this->from(route('checkout.show', $this->momo()))->post(route('checkout.store', $this->momo()), [
            'quantity' => 1,
            'customer_name' => 'Ram',
            'gateway' => 'connectips',
        ]);

        $response->assertRedirect(route('checkout.show', $this->momo()));
        $response->assertSessionHasErrors('gateway');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_order_page_can_refresh_pending_payment_status(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $this->fakeKhaltiInitiation();

        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Hari Thapa');
        $service->startPayment($order, 'khalti');
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup(['total_amount' => 65000]);

        $this->from(route('orders.show', $order))
            ->post(route('orders.refresh', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_failed_order_can_retry_with_a_new_payment_attempt(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Gita Karki');

        $oldPayment = Payment::query()->create([
            'order_id' => $order->id,
            'ulid' => (string) Str::ulid(),
            'gateway' => 'khalti',
            'reference_id' => $order->order_number.'-OLD1',
            'amount' => $order->total,
            'currency' => 'NPR',
            'status' => PaymentStatus::Failed,
            'failure_reason' => 'declined',
        ]);

        $order->update(['status' => OrderStatus::Failed]);

        $this->fakeKhaltiInitiation('PIDX_RETRY_2', 'https://test-pay.khalti.test/?pidx=PIDX_RETRY_2');

        $this->post(route('orders.retry', $order), ['gateway' => 'khalti'])
            ->assertRedirect('https://test-pay.khalti.test/?pidx=PIDX_RETRY_2');

        $order->refresh();

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(2, $order->payments()->count());
        $latest = $order->payments()->latest('id')->first();
        $this->assertSame('PIDX_RETRY_2', $latest->reference_id);
        $this->assertNotSame($oldPayment->reference_id, $latest->reference_id);
        $this->assertSame(PaymentStatus::Pending, $latest->status);
    }
}
