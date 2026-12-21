<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\CheckoutService;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Novasemantics\Payngin\Enums\PaymentStatus;
use Novasemantics\Payngin\Enums\RefundStatus;
use Tests\Concerns\ConfiguresPayngin;
use Tests\TestCase;

class OrderAdminTest extends TestCase
{
    use ConfiguresPayngin;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        $this->configureTestGateways();
    }

    /**
     * @return array{0: Order, 1: Payment}
     */
    private function paidKhaltiOrder(): array
    {
        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Ram Bahadur', 'ram@example.com', '9800000000');

        $this->fakeKhaltiInitiation();
        $service->startPayment($order, 'khalti');
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup(['total_amount' => 65000]);
        $this->get(route('payments.callback', [
            'gateway' => 'khalti',
            'order' => $order->order_number,
        ]).'?'.http_build_query([
            'pidx' => 'PIDX_DEMO_1',
            'purchase_order_id' => 'IGNORED-MERCHANT-REF',
            'status' => 'Completed',
            'transaction_id' => 'TXN_DEMO_1',
        ]))->assertRedirect(route('orders.show', $order));

        return [$order->fresh(), $payment->fresh()];
    }

    public function test_admin_orders_index_shows_orders_stats_filters_and_search(): void
    {
        $service = app(CheckoutService::class);
        $paidOrder = $service->createOrder($this->momo(), 1, 'Ram Bahadur', 'ram@example.com');
        $paidOrder->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $pendingOrder = $service->createOrder($this->momo(), 2, 'Sita Sharma');

        $this->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertSee($pendingOrder->order_number)
            ->assertSee('Collected (gross)')
            ->assertSee('NPR 650.00')
            ->assertSee('Sita Sharma');

        $this->get(route('admin.orders.index', ['status' => 'paid']))
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertDontSee($pendingOrder->order_number);

        $this->get(route('admin.orders.index', ['q' => 'Sita']))
            ->assertOk()
            ->assertSee($pendingOrder->order_number)
            ->assertDontSee($paidOrder->order_number);
    }

    public function test_admin_order_detail_shows_payments_payloads_timeline_and_refund_form(): void
    {
        [$order, $payment] = $this->paidKhaltiOrder();

        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Payment attempts (1)')
            ->assertSee($payment->ulid)
            ->assertSee($payment->reference_id)
            ->assertSee('PIDX_DEMO_1')
            ->assertSee('TXN_DEMO_1')
            ->assertSee('Raw payloads')
            ->assertSee('Activity timeline')
            ->assertSee('Payment initiated via Khalti')
            ->assertSee('Payment confirmed')
            ->assertSee('Refund amount (NPR)')
            ->assertSee('Completed');
    }

    public function test_admin_can_refresh_a_pending_payment(): void
    {
        $this->configureGateway('khalti');
        $this->disableGateway('esewa');

        $this->fakeKhaltiInitiation();
        $service = app(CheckoutService::class);
        $order = $service->createOrder($this->momo(), 1, 'Hari Thapa');
        $service->startPayment($order, 'khalti');
        $payment = Payment::query()->sole();

        $this->fakeKhaltiLookup(['total_amount' => 65000]);

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.payments.refresh', [$order, $payment]))
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('success');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame('TXN_DEMO_1', $payment->fresh()->transaction_id);
    }

    public function test_admin_can_partially_refund_a_khalti_payment(): void
    {
        [$order, $payment] = $this->paidKhaltiOrder();

        $this->fakeKhaltiRefund();

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.payments.refund', [$order, $payment]), [
                'amount' => '325.00',
                'reason' => 'Partial goodwill refund',
            ])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('success');

        $refund = Refund::query()->sole();
        $this->assertSame(RefundStatus::Completed, $refund->status);
        $this->assertSame(32500, $refund->amount);
        $this->assertSame('Partial goodwill refund', $refund->reason);
        $this->assertSame('TXN_DEMO_1', $refund->transaction_id);
        $this->assertSame('Transaction refund successful.', $refund->gateway_status);
        $this->assertIsArray($refund->raw);

        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->fresh()->status);
        $this->assertSame(32500, $payment->fresh()->refundedTotal());
        $this->assertSame(OrderStatus::PartiallyRefunded, $order->fresh()->status);
        $this->assertTrue(OrderActivity::query()->where('type', 'refund.completed')->exists());

        $this->get(route('admin.orders.show', $order->fresh()))
            ->assertOk()
            ->assertSee('Partially refunded')
            ->assertSee('Partial goodwill refund')
            ->assertSee('NPR 325.00');
    }

    public function test_admin_stores_failed_refund_and_leaves_payment_paid(): void
    {
        [$order, $payment] = $this->paidKhaltiOrder();

        $this->fakeKhaltiRefund('TXN_DEMO_1', 'Refund could not be processed.');

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.payments.refund', [$order, $payment]), [
                'amount' => '100.00',
                'reason' => 'Test failed refund',
            ])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('error');

        $refund = Refund::query()->sole();
        $this->assertSame(RefundStatus::Failed, $refund->status);
        $this->assertSame('Refund could not be processed.', $refund->failure_reason);

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(0, $payment->fresh()->refundedTotal());
        $this->assertTrue(OrderActivity::query()->where('type', 'refund.failed')->exists());
    }

    public function test_admin_refund_validation_and_unsupported_gateway_handling(): void
    {
        [$order, $payment] = $this->paidKhaltiOrder();

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.payments.refund', [$order, $payment]), ['amount' => 'abc'])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHasErrors('amount');

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.payments.refund', [$order, $payment]), ['amount' => '9999.00'])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('error');

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        $esewaOrder = app(CheckoutService::class)->createOrder($this->momo(), 1, 'Esewa Buyer');
        $esewaPayment = Payment::query()->create([
            'order_id' => $esewaOrder->id,
            'ulid' => (string) Str::ulid(),
            'gateway' => 'esewa',
            'reference_id' => $esewaOrder->order_number.'-TEST',
            'transaction_id' => 'ESEWA_TXN_1',
            'amount' => 65000,
            'currency' => 'NPR',
            'status' => PaymentStatus::Paid,
        ]);
        $esewaOrder->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);

        $this->from(route('admin.orders.show', $esewaOrder))
            ->post(route('admin.payments.refund', [$esewaOrder, $esewaPayment]), ['amount' => '100.00'])
            ->assertRedirect(route('admin.orders.show', $esewaOrder))
            ->assertSessionHas('error');

        $this->assertSame(0, Refund::query()->count());
    }

    public function test_admin_refund_requires_provider_transaction_id(): void
    {
        [$order, $payment] = $this->paidKhaltiOrder();
        $payment->update(['transaction_id' => null]);

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.payments.refund', [$order, $payment]), ['amount' => '100.00'])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('error', 'No provider transaction ID yet — re-check status first.');

        $this->assertSame(0, Refund::query()->count());
    }

    public function test_payment_actions_reject_payments_from_another_order(): void
    {
        [$order, $payment] = $this->paidKhaltiOrder();
        $otherOrder = app(CheckoutService::class)->createOrder($this->momo(), 1, 'Other Buyer');

        $this->post(route('admin.payments.refresh', [$otherOrder, $payment]))->assertNotFound();
        $this->post(route('admin.payments.refund', [$otherOrder, $payment]), ['amount' => '10.00'])->assertNotFound();
    }
}
