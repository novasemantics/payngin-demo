<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Payngin Demo Store')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="{{ route('shop.index') }}">
            <span class="brand-mark">P</span>
            <span class="brand-text"><strong>Payngin</strong><small>demo store</small></span>
        </a>
        <nav class="nav">
            <a href="{{ route('shop.index') }}" class="{{ request()->routeIs('shop.*', 'checkout.*', 'orders.*') ? 'active' : '' }}">Shop</a>
            <a href="{{ route('admin.orders.index') }}" class="{{ request()->routeIs('admin.*') ? 'active' : '' }}">Orders admin</a>
        </nav>
    </div>
</header>

<main class="container page">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if (session('info'))
        <div class="alert alert-info">{{ session('info') }}</div>
    @endif

    @yield('content')
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span>Local demo — no auth, fake products, SQLite state.</span>
        <span>Payments by <code>novasemantics/payngin</code> · <a href="{{ url('/api/products') }}">JSON API</a></span>
    </div>
</footer>
</body>
</html>
