<?php

use App\Http\Controllers\VoucherController;
use App\Http\Middleware\AuthenticateShop;
use Illuminate\Support\Facades\Route;

Route::middleware([AuthenticateShop::class, 'throttle:voucher-api'])->prefix('vouchers')->group(function () {
    // Merchant
    Route::post('/', [VoucherController::class, 'store']);
    Route::get('{code}', [VoucherController::class, 'show']);
    Route::post('{code}/block', [VoucherController::class, 'block']);

    // Checkout
    Route::post('{code}/redeem', [VoucherController::class, 'redeem']);
    Route::post('{code}/refund', [VoucherController::class, 'refund']);
});
