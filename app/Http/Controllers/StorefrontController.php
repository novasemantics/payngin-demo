<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CheckoutService;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(CheckoutService $checkout): View
    {
        $products = Product::query()->where('active', true)->orderBy('id')->get();
        $gateways = $checkout->gatewayCatalog();

        return view('shop.index', compact('products', 'gateways'));
    }
}
