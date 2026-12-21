<?php

return [
    'esewa' => [
        'label' => 'eSewa',
        'tagline' => 'Pay with eSewa wallet or linked bank (ePay v2)',
        'emoji' => '🟢',
        'color' => '#60BB46',
        'hint' => 'Set ESEWA_PRODUCT_CODE and ESEWA_SECRET_KEY in .env',
    ],
    'khalti' => [
        'label' => 'Khalti',
        'tagline' => 'Wallet, bank, cards & connectIPS via Khalti KPG-2',
        'emoji' => '🟣',
        'color' => '#5C2D91',
        'hint' => 'Set KHALTI_SECRET_KEY (test-admin.khalti.com) in .env',
    ],
    'fonepay' => [
        'label' => 'Fonepay',
        'tagline' => 'Pay from any Fonepay-enabled mobile banking app',
        'emoji' => '🔴',
        'color' => '#E31E24',
        'hint' => 'Set FONEPAY_MERCHANT_CODE and FONEPAY_SECRET_KEY in .env',
    ],
    'connectips' => [
        'label' => 'ConnectIPS',
        'tagline' => 'Direct bank account payment (NCHL)',
        'emoji' => '🔵',
        'color' => '#0B5CAB',
        'hint' => 'Set CONNECTIPS_* credentials and CREDITOR.pfx in .env',
    ],
    'stripe' => [
        'label' => 'Stripe',
        'tagline' => 'Cards, wallets & more via Stripe Checkout',
        'emoji' => '💳',
        'color' => '#635BFF',
        'hint' => 'Set STRIPE_SECRET_KEY in .env',
    ],
];
