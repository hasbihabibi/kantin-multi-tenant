<?php

use App\Models\Tenant;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::get('/kitchen', fn (Tenant $tenant) => view('kitchen::tenant.kitchen-board', ['tenant' => $tenant]))
        ->name('kitchen');
});
