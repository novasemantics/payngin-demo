<?php

use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index'])->name('shop.index');

Route::get('/checkout/{product}', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout/{product}', [CheckoutController::class, 'store'])->name('checkout.store');

Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::post('/orders/{order}/refresh', [OrderController::class, 'refresh'])->name('orders.refresh');
Route::post('/orders/{order}/pay', [OrderController::class, 'retry'])->name('orders.retry');

Route::get('/payments/callback/{gateway}/{order?}', PaymentCallbackController::class)->name('payments.callback');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/payments/{payment}/refresh', [AdminPaymentController::class, 'refresh'])->name('payments.refresh');
    Route::post('/orders/{order}/payments/{payment}/refund', [AdminPaymentController::class, 'refund'])->name('payments.refund');
});
