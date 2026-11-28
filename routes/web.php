<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\StockController;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth'])->group(function () {
    Route::post('/stocks', [StockController::class, 'store'])->name('stocks.store');
    Route::apiResource('products', ProductController::class);
});

