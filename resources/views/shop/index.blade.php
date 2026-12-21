@extends('layouts.app')

@section('title', 'Payngin Demo Store')

@section('content')
    <section class="hero">
        <div class="hero-copy">
            <span class="eyebrow">Nepal payments · demo storefront</span>
            <h1>Souvenirs from Nepal,<br>paid the real way.</h1>
            <p class="lead">
                A fake little shop wired to a real payment package. Pick a product, choose a gateway,
                and you will be sent to the gateway's sandbox — then come back to an order page backed by
                real payment records.
            </p>
            <div class="gateway-strip">
                @foreach ($gateways as $gateway)
                    <span class="gateway-chip {{ $gateway['available'] ? 'is-on' : 'is-off' }}" title="{{ $gateway['available'] ? 'Configured and ready' : $gateway['hint'] }}">
                        <span class="dot" style="background: {{ $gateway['color'] }}"></span>
                        {{ $gateway['label'] }}
                        @unless ($gateway['available'])
                            <em>not configured</em>
                        @endunless
                    </span>
                @endforeach
            </div>
        </div>

        <aside class="hero-card">
            <span class="eyebrow">How this demo flows</span>
            <ol class="steps">
                <li><span>01</span><div><strong>Pick a product</strong><small>Fake catalog, integer minor-unit prices.</small></div></li>
                <li><span>02</span><div><strong>Choose a gateway</strong><small>Unified Payngin checkout request.</small></div></li>
                <li><span>03</span><div><strong>Pay in sandbox</strong><small>Hosted gateway page (eSewa / Khalti / Fonepay / Stripe).</small></div></li>
                <li><span>04</span><div><strong>See it in admin</strong><small>Orders, payment attempts, timelines, refunds.</small></div></li>
            </ol>
            <a class="btn btn-secondary btn-block" href="{{ route('admin.orders.index') }}">Open orders admin →</a>
        </aside>
    </section>

    <section class="products-section">
        <div class="section-head">
            <div>
                <span class="eyebrow">The shelf</span>
                <h2>Pick something</h2>
            </div>
            <span class="muted">{{ $products->count() }} products · prices in NPR</span>
        </div>

        <div class="product-grid">
            @foreach ($products as $product)
                <article class="product-card">
                    <a class="product-art art-{{ $loop->index % 4 }}" href="{{ route('checkout.show', $product) }}" aria-hidden="true" tabindex="-1">
                        <span>{{ $product->emoji }}</span>
                    </a>
                    <div class="product-body">
                        <div class="product-meta">
                            <span class="eyebrow">{{ $product->category }}</span>
                            <span class="price">{{ $product->money()->format() }}</span>
                        </div>
                        <h3>{{ $product->name }}</h3>
                        <p>{{ $product->description }}</p>
                        <a class="btn btn-primary btn-block" href="{{ route('checkout.show', $product) }}">Buy now →</a>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endsection
