<?php

use App\Modules\Ordering\Http\Controllers\CustomerWelcomeController;
use App\Modules\Ordering\Http\Controllers\OrderStatusController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::customer(function (): void {
    Route::get('/meja', CustomerWelcomeController::class)->name('welcome');
    Route::get('/checkout', fn (string $canteen) => view('ordering::checkout', ['canteen' => $canteen]))->name('checkout');
    Route::get('/order', OrderStatusController::class)->name('order.show');
});
