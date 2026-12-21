<?php

use App\Http\Controllers\Api\AdminOrderController;
use App\Http\Controllers\Api\AdminPaymentController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

Route::get('/products', [ProductController::class, 'index'])->name('api.products.index');
Route::get('/gateways', [CheckoutController::class, 'gateways'])->name('api.gateways.index');

Route::post('/orders', [CheckoutController::class, 'store'])->name('api.orders.store');
Route::get('/orders/{order}', [CheckoutController::class, 'show'])->name('api.orders.show');
Route::post('/orders/{order}/pay', [CheckoutController::class, 'pay'])->name('api.orders.pay');
Route::post('/orders/{order}/refresh', [CheckoutController::class, 'refresh'])->name('api.orders.refresh');

Route::prefix('admin')->name('api.admin.')->group(function (): void {
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/payments/{payment}/refresh', [AdminPaymentController::class, 'refresh'])->name('payments.refresh');
    Route::post('/payments/{payment}/refund', [AdminPaymentController::class, 'refund'])->name('payments.refund');
});
