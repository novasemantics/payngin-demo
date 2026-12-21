# Payngin Demo Store

A small, fake storefront wired to the stateless `novasemantics/payngin` SDK from `~/Code/Packages/payngin` (Composer path repository symlink).

- **Blade storefront + checkout** with real provider initiation, server-side verification, lookups, and refunds.
- **Demo-owned payment state**: this app owns the `payments` and `refunds` tables, status transitions, callback route, and order activity timeline.
- **Orders admin** (no auth) to inspect orders, payment attempts, raw request/response payloads, activity timeline, re-check status, and refund.
- **JSON API variant** for a future SPA / mobile frontend (same state and services as the Blade pages).
- SQLite state, no auth, no build step (plain CSS in `public/css/app.css`), fake product catalog.

The SDK itself has no database, models, migrations, routes, controllers, events, commands, or webhooks. It only creates payments, verifies callbacks, looks up statuses, and refunds where supported.

## Local URL

Served by Yerd from `~/Code/Laravel` (parked `.test` sites):

**http://payngin-demo.test**

No `npm install`/`vite build` is needed — views use `public/css/app.css`.

## Setup

Package is linked via Composer path repository (`../../Packages/payngin`, symlinked):

```bash
cd ~/Code/Laravel/payngin-demo
composer install
php artisan migrate:fresh --seed   # products + demo payments/refunds tables
php artisan test
```

`.env` is already configured with sandbox credentials for Fonepay, eSewa, and Khalti below. Payngin has no default driver: every SDK call names the gateway, and the demo checkout lets you choose any configured one.

## Gateway configuration (`.env`)

| Gateway | Status in `.env` | Env keys |
|---|---|---|
| **Fonepay Web** | Sandbox ready (public dev sample, legacy verification) | `FONEPAY_ENVIRONMENT=sandbox`, `FONEPAY_MERCHANT_CODE=NBQM`, `FONEPAY_SECRET_KEY=a7e3512f5032480a83137793cb2021dc`, `FONEPAY_VERIFICATION_MODE=auto` |
| **eSewa ePay v2** | Sandbox creds present, host unreachable on 2026-12-20 | `ESEWA_ENVIRONMENT=sandbox`, `ESEWA_PRODUCT_CODE=EPAYTEST`, `ESEWA_SECRET_KEY=8gBm/:&EnhH.1/q` |
| **Khalti KPG-2** | Sandbox configured (initiation + lookup verified live) | Set `KHALTI_ENVIRONMENT=sandbox`, `KHALTI_SECRET_KEY=<merchant live_secret_key>`, `PAYNGIN_WEBSITE_URL=http://payngin-demo.test`. Sign up at `https://test-admin.khalti.com/#/join/merchant` (sandbox OTP `987654`) and copy the dashboard key; it is per-merchant and stays out of git. Test payer IDs `9800000000`–`9800000005`, MPIN `1111`, OTP `987654`. |
| **ConnectIPS** | Add creds to enable | `CONNECTIPS_MERCHANT_ID`, `CONNECTIPS_APP_ID`, `CONNECTIPS_APP_NAME`, `CONNECTIPS_PASSWORD`, `CONNECTIPS_PFX_PATH` (+ `CONNECTIPS_PFX_PASSWORD`) and `CONNECTIPS_BASE_URL=https://uat.connectips.com` |
| **Stripe** | Sandbox configured (endpoint verified live) | `STRIPE_SECRET_KEY` (`sk_test_...` for test mode, `sk_live_...` for live), optional `STRIPE_BASE_URL` |

Unconfigured gateways are shown disabled at checkout with a hint. Khalti's test wallet credentials are public, but its server API key (`live_secret_key`) is generated per sandbox merchant account, so it cannot be shipped in the repo; the demo's local `.env` uses a sandbox merchant key from a local project. On 2026-12-21 the Khalti sandbox hosts (`dev.khalti.com`, `test-pay.khalti.com`) were reachable.

> **eSewa sandbox note (2026-12-20):** `rc-epay.esewa.com.np` (163.61.249.119) timed out / was unreachable from this network, while the eSewa production host rejects the public `EPAYTEST` credentials. Keep the eSewa credentials for when the sandbox network is reachable (or override `ESEWA_FORM_URL` / `ESEWA_STATUS_URL`), or choose Fonepay/Khalti at checkout.

Gateway API caps are now `{refunds, partial_refunds, status_lookup}`. Khalti is the only configured gateway with refunds (`SupportsRefunds`, full + partial). Fonepay, eSewa, and ConnectIPS support initiation/verification/status lookup but not API refunds.

Live verification on 2026-12-20 through Yerd:
- eSewa checkout produced the signed auto-submit form to `rc-epay.esewa.com.np` with the correct amount (Rs 1,300.00 for qty 2), though the sandbox host was later unreachable.
- Fonepay checkout redirect was accepted by the dev gateway (`303` → `dev.fonepay.com` payment page).

Live verification on 2026-12-21 through Yerd:
- Khalti checkout returned `302` to `https://test-pay.khalti.com/?pidx=...`; `lookup($pidx, Money::npr(65000))` returned `Pending` with `NPR 650.00` for the order.
- Calling the Khalti callback with the real `pidx` but a forged `status=Completed` left the payment pending, because `verify()` confirmed with Khalti's lookup API rather than trusting callback params.
- Completed two live Khalti sandbox payments with test wallet `9800000005` / MPIN `1111` / OTP `987654`; the browser returned to the demo callback and marked orders paid (`Completed`, real `transaction_id`).
- Live Khalti partial refund (`amount=5000` minor units on NPR 100 → NPR 50) and full refund (`amount=10000`) both returned `Transaction refund successful.`; post-full-refund lookup returned `Completed, refunded: true`; post-partial lookup stayed `Completed, refunded: false`.
- eSewa sandbox `rc-epay.esewa.com.np` was still unreachable; production status API accepted `EPAYTEST` with bare and two-decimal amounts, production form rejected `EPAYTEST` as expected.
- Fonepay dev redirect accepted both `650` and `650.50`, rejected a reused PRN with `409 Duplicate PRN`, and validated our legacy verification DV (valid → `No data found for verification`, invalid → `Data Validation Failed`).

Live completion of a payment still requires a browser/sandbox payer; CI uses `Http::fake()` fixtures.

## How the Blade flow works

1. `GET /` — seeded products; Buy now → `GET /checkout/{product:slug}`.
2. `POST /checkout/{product}` — validates, creates `Order` + `OrderItem`, creates a demo `Payment` row in `pending`, then calls `CheckoutService::startPayment()`; the driver generates the payment reference id.
3. `CheckoutService` builds `PaymentRequest::make(Money::npr($total))->description(...)->customer(...)->returnUrl(route('payments.callback', ['gateway' => $gateway, 'order' => $order->order_number]))` and calls `app(Payngin::class)->driver($gateway)->createPayment($request)`.
4. For hosted gateways (`Khalti`, `Fonepay`) the initiation redirects to the provider. For form-post gateways (`eSewa`, `ConnectIPS`) the package returns the auto-submitting form HTML. The request initiation is stored in `payments.request_payload`, and `initiation->referenceId` (driver-generated id, Khalti `pidx`, or Stripe `cs_...`) is stored in `payments.reference_id`.
5. The gateway returns to the **demo-owned route** `GET /payments/callback/{gateway}/{order?}` (`PaymentCallbackController`). It calls `driver->verify($request)` (for ConnectIPS it resolves the demo payment by `TXNID` and passes `Money`), finds the matching demo `Payment`, and applies the `PaymentResult` via `CheckoutService::applyResult()`. Khalti callbacks are bound to the stored `reference_id` (`pidx`); a `pidx` that doesn't match a pending demo payment is rejected instead of resolving by callback `purchase_order_id`.
6. `applyResult()` stores `status`, `gateway_status`, `transaction_id`, `failure_reason`, and `response_payload`, maps the order status from the package `PaymentStatus`, sets `paid_at`, and writes `OrderActivity` entries (`payment.status`, `payment.completed`). If the provider reports an amount different from the demo payment amount, the result is downgraded to `ambiguous` (`failure_reason: amount_mismatch`) and never marks the order paid.
7. Special cases: eSewa failure callbacks with no `data` fall back to `driver->lookup($payment->reference_id, $payment->money())` for the latest pending payment; invalid callbacks/signatures record `payment.verification_failed` and redirect with an error; transport errors keep the payment pending and flash an error asking to check status later. Never a 500.
8. Order page (`GET /orders/{order:order_number}`) shows status, items, payment attempts, references, provider references/transaction IDs, and a **Check payment status** button (`POST /orders/{order}/refresh` → `driver->lookup($payment->reference_id, $payment->money())`) or retry with another gateway (`POST /orders/{order}/pay` → new demo `Payment` attempt + new `reference_id`).
9. Admin: `GET /admin/orders` (stats, filters, search) → `GET /admin/orders/{order}` with attempts, raw payloads from the demo tables, timeline, re-check and refund actions. Refunds check `SupportsRefunds`/capabilities, require `payment->transaction_id`, parse rupees with `AmountParser::toMoney(..., Currency::NPR)`, call `driver->refund($transactionId, RefundRequest::make($money)->reason(...))`, store a demo `Refund` row (`completed`/`failed`), recalculate refunded total from completed demo refunds, and update payment/order status (`partially_refunded` / `refunded`) plus activity.

### Routes (Blade)

| Method | URI | Name | Purpose |
|---|---|---|---|
| GET | `/` | `shop.index` | Product grid |
| GET | `/checkout/{product}` | `checkout.show` | Checkout form with prefilled sample customer details (product uses slug) |
| POST | `/checkout/{product}` | `checkout.store` | Create order, demo payment, start provider initiation |
| GET | `/orders/{order}` | `orders.show` | Order status + payment attempts |
| POST | `/orders/{order}/refresh` | `orders.refresh` | Provider lookup on latest pending/ambiguous payment |
| POST | `/orders/{order}/pay` | `orders.retry` | New payment attempt (new reference id) on a retryable order |
| GET | `/payments/callback/{gateway}/{order?}` | `payments.callback` | Demo callback route: verify + apply result |
| GET | `/admin/orders` | `admin.orders.index` | Orders admin list |
| GET | `/admin/orders/{order}` | `admin.orders.show` | Order + payments + timeline + refund form |
| POST | `/admin/orders/{order}/payments/{payment}/refresh` | `admin.payments.refresh` | Look up one payment |
| POST | `/admin/orders/{order}/payments/{payment}/refund` | `admin.payments.refund` | Refund (rupee amount, e.g. `325.00`) |

## Demo database tables

- `payments`: `order_id`, `ulid` (route key), `gateway`, `reference_id` (single lookup/reference id), `transaction_id` (provider txn id after completion), `amount` (minor units int), `currency`, `status` (cast to package `PaymentStatus`), `gateway_status`, `failure_reason`, `request_payload` JSON, `response_payload` JSON, timestamps.
- `refunds`: `payment_id`, `ulid`, `amount`, `currency`, `status` (cast to package `RefundStatus`), `reason`, `transaction_id`, `gateway_status`, `failure_reason`, `raw` JSON, timestamps.
- Orders have `payments(): HasMany` and `latestPayment(): HasOne`; demo `Payment` has `refunds(): HasMany`, `refundedTotal()`, `refundableAmount()`.

## JSON API variant (for a future SPA / mobile app)

No auth, JSON only. Ready for a separate API-based frontend later; the Blade app remains the reference.

| Method | URI | Purpose |
|---|---|---|
| GET | `/api/products` | Active products |
| GET | `/api/gateways` | Gateway catalog: availability + `capabilities` (`refunds`, `partial_refunds`, `status_lookup`) + labels |
| POST | `/api/orders` | Create order + demo payment + start payment. Body: `product_id`, `quantity` (1–5), `customer_name`, optional `customer_email`, `customer_phone`, `gateway`. Returns `201` with `data.order` and `data.initiation` (`type: redirect\|form_post`, `reference_id`, `url`, `fields?`) |
| GET | `/api/orders/{order}` | Order status, items, payments, `latest_payment` (`reference_id`, `transaction_id`, `status`, etc.), retryable flag, `available_gateways` |
| POST | `/api/orders/{order}/pay` | New attempt for a retryable order (`gateway`) → `201` initiation |
| POST | `/api/orders/{order}/refresh` | Lookup pending payment → updated order |
| GET | `/api/admin/orders` | Admin list (`?status=paid&q=...`, paginated) |
| GET | `/api/admin/orders/{order}` | Admin detail incl. activities, payments, raw request/response payloads, refunds |
| POST | `/api/admin/payments/{payment}/refresh` | Look up one payment (payment route key is `ulid`) |
| POST | `/api/admin/payments/{payment}/refund` | Refund body `{ "amount": "100.00", "reason": "..." }`; stores demo refund and returns `201` with updated payment/order |

Example:

```bash
curl -s http://payngin-demo.test/api/products
curl -s http://payngin-demo.test/api/gateways
curl -s -X POST http://payngin-demo.test/api/orders \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"product_id":1,"quantity":1,"customer_name":"Ram","gateway":"esewa"}'
# → data.initiation = { type: "form_post", reference_id: "XXXXXXXXXXXXXXXX", url: "https://rc-epay.esewa...", fields: {...} }

curl -s http://payngin-demo.test/api/orders/ORD-XXXXXX
curl -s -X POST http://payngin-demo.test/api/orders/ORD-XXXXXX/refresh
```

The initiation's return URL is the demo callback route `GET /payments/callback/{gateway}/{order}`; a future SPA can poll `GET /api/orders/{order}` or be adapted to return JSON from its own callback controller.

## Demo-specific files

- `app/Services/CheckoutService.php` — order creation, unique per-attempt payment creation, `PaymentRequest::returnUrl()` callback wiring, initiation persistence, `applyResult()`, `applyRefundResult()`, catalog/capabilities, order lookup helper.
- `app/Models/{Payment,Refund,Order,OrderItem,OrderActivity,Product}.php`, `app/Enums/OrderStatus.php`
- `app/Http/Controllers/PaymentCallbackController.php` — demo-owned callback route (verify/lookup/error handling).
- `app/Http/Controllers/{StorefrontController,CheckoutController,OrderController}.php`
- `app/Http/Controllers/Admin/{OrderController,PaymentController}.php`
- `app/Http/Controllers/Api/{ProductController,CheckoutController,AdminOrderController,AdminPaymentController}.php`
- `app/Support/OrderPresenter.php` — JSON shapes for API + Blade label/tone helpers.
- `database/migrations/2026_12_20_000005_create_payments_table.php`, `2026_12_20_000006_create_refunds_table.php`
- `config/gateways.php`, `public/css/app.css`, `resources/views/...`
- Demo tests: `tests/Concerns/ConfiguresPayngin.php` + `tests/Feature/{CheckoutWebTest,OrderAdminTest,ApiTest,ExampleTest}.php` — **25 tests / 274 assertions** passing, with provider HTTP mocked via `Http::fake()`.

## Notes

- No authentication anywhere; admin and API are open for local testing only.
- The demo owns all state: package models, migrations, events, listeners, routes, and `payngin:reconcile` are no longer used.
- Provider amounts are integer minor units internally (`Money::npr`), with rupee strings parsed via `AmountParser::toMoney($value, Currency::NPR)` for refunds.
- Order/Payment status labels and tones live in `OrderPresenter` using the package `PaymentStatus`/`RefundStatus` enums.
