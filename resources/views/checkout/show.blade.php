@extends('layouts.app')

@section('title', 'Checkout — '.$product->name)

@section('content')
    <a class="back-link" href="{{ route('shop.index') }}">← Back to shop</a>

    <div class="split">
        <section class="panel">
            <span class="eyebrow">Checkout</span>
            <h1>{{ $product->name }}</h1>
            <p class="lead">{{ $product->description }}</p>

            <form method="POST" action="{{ route('checkout.store', $product) }}" class="form" id="checkout-form" novalidate>
                @csrf

                <div class="form-row">
                    <label class="field">
                        <span>Your name</span>
                        <input type="text" name="customer_name" value="{{ old('customer_name', $prefill['name']) }}" required maxlength="120" placeholder="Ram Bahadur" autocomplete="name">
                        @error('customer_name')<em class="field-error">{{ $message }}</em>@enderror
                    </label>
                    <label class="field">
                        <span>Phone <small>optional</small></span>
                        <input type="text" name="customer_phone" value="{{ old('customer_phone', $prefill['phone']) }}" maxlength="40" placeholder="9800000000" autocomplete="tel">
                        @error('customer_phone')<em class="field-error">{{ $message }}</em>@enderror
                    </label>
                </div>

                <div class="form-row">
                    <label class="field">
                        <span>Email <small>optional</small></span>
                        <input type="email" name="customer_email" value="{{ old('customer_email', $prefill['email']) }}" maxlength="190" placeholder="ram@example.com" autocomplete="email">
                        @error('customer_email')<em class="field-error">{{ $message }}</em>@enderror
                    </label>
                    <label class="field field-small">
                        <span>Quantity</span>
                        <select name="quantity" id="quantity">
                            @for ($i = 1; $i <= 5; $i++)
                                <option value="{{ $i }}" @selected((int) old('quantity', 1) === $i)>{{ $i }}</option>
                            @endfor
                        </select>
                        @error('quantity')<em class="field-error">{{ $message }}</em>@enderror
                    </label>
                </div>

                <fieldset class="gateway-fieldset">
                    <legend>Pay with</legend>
                    @foreach ($gateways as $key => $gateway)
                        <label class="gateway-option {{ $gateway['available'] ? '' : 'is-disabled' }}" style="--gw: {{ $gateway['color'] }}">
                            <input type="radio" name="gateway" value="{{ $key }}"
                                   @disabled(! $gateway['available'])
                                   @checked(old('gateway', $defaultGateway) === $key)>
                            <span class="gateway-icon">{{ $gateway['emoji'] }}</span>
                            <span class="gateway-info">
                                <strong>{{ $gateway['label'] }}</strong>
                                <span class="gateway-tagline">{{ $gateway['tagline'] }}</span>
                                @if ($gateway['available'])
                                    @if ($gateway['capability_labels'] !== [])
                                        <span class="gateway-tags">
                                            @foreach ($gateway['capability_labels'] as $label)
                                                <span class="tag">{{ $label }}</span>
                                            @endforeach
                                        </span>
                                    @endif
                                @else
                                    <span class="gateway-hint">{{ $gateway['hint'] }}</span>
                                @endif
                            </span>
                            <span class="radio-dot"></span>
                        </label>
                    @endforeach
                    @error('gateway')<em class="field-error">{{ $message }}</em>@enderror
                </fieldset>

                <button class="btn btn-primary btn-block btn-lg" type="submit" id="pay-button" @disabled($available === [])>
                    Pay {{ $product->money()->format() }}
                </button>

                @if ($available === [])
                    <p class="muted center">No payment gateway is configured. Add credentials to <code>.env</code> first.</p>
                @else
                    <p class="fineprint">You'll leave this demo for the gateway's hosted page. Your card/wallet details never touch this app.</p>
                @endif
            </form>
        </section>

        <aside class="panel summary">
            <span class="eyebrow">Order summary</span>
            <div class="summary-product">
                <span class="summary-emoji">{{ $product->emoji }}</span>
                <div>
                    <strong>{{ $product->name }}</strong>
                    <span class="muted">{{ $product->money()->format() }} each</span>
                </div>
            </div>

            <dl class="totals">
                <div><dt>Subtotal</dt><dd id="summary-subtotal">{{ $product->money()->format() }}</dd></div>
                <div><dt>Shipping</dt><dd>Free</dd></div>
                <div class="grand"><dt>Total</dt><dd id="summary-total">{{ $product->money()->format() }}</dd></div>
            </dl>

            <ul class="reassure">
                <li>Real gateway signatures &amp; server-side verification</li>
                <li>Order + payment attempts stored in SQLite</li>
                <li>Admin shows raw (redacted) payloads and events</li>
            </ul>
        </aside>
    </div>

    <script>
        (function () {
            const unitPrice = {{ $product->price }};
            const select = document.getElementById('quantity');
            const subtotal = document.getElementById('summary-subtotal');
            const total = document.getElementById('summary-total');
            const payButton = document.getElementById('pay-button');

            const format = (minorUnits) => 'NPR ' + (minorUnits / 100).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });

            function update() {
                const quantity = parseInt(select.value, 10) || 1;
                const amount = unitPrice * quantity;
                subtotal.textContent = format(amount);
                total.textContent = format(amount);
                if (payButton) {
                    payButton.textContent = 'Pay ' + format(amount);
                }
            }

            select.addEventListener('change', update);
            update();
        })();
    </script>
@endsection
