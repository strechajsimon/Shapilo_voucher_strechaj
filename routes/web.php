<?php

use App\Http\Controllers\VoucherBalanceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/{shop:slug}/poukazka', [VoucherBalanceController::class, 'show'])->name('voucher.balance');
// 10 lookups per minute per IP: codes are unguessable, this just keeps scanners off.
Route::post('/{shop:slug}/poukazka', [VoucherBalanceController::class, 'check'])->middleware('throttle:voucher-form');
