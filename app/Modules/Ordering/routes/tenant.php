<?php

use App\Models\Tenant;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::get('/pre-order', fn (Tenant $tenant) => view('ordering::tenant.pre-order-settings', ['tenant' => $tenant]))
        ->name('pre-order-settings');
});
