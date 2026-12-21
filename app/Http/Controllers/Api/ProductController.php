<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(): JsonResponse
    {
        $products = Product::query()->where('active', true)->orderBy('id')->get();

        return response()->json([
            'data' => $products->map(static fn (Product $product): array => OrderPresenter::product($product))->values()->all(),
        ]);
    }
}
