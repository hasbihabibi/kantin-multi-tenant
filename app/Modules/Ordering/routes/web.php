<?php

use App\Modules\Ordering\Http\Controllers\CustomerBroadcastAuthController;
use App\Modules\Ordering\Http\Controllers\ResolveTableQrController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::web(function (): void {
    Route::get('/q/{token}', ResolveTableQrController::class)
        ->middleware('throttle:qr-scan')
        ->name('customer.scan');
    // UC-09: otorisasi channel privat pelacakan untuk pelanggan anonim (dipakai Echo di portal pelanggan).
    Route::post('/broadcasting/customer-auth', CustomerBroadcastAuthController::class)->name('customer.broadcast-auth');
});
