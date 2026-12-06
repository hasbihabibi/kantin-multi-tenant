<?php

use App\Models\Tenant;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::get('/withdrawals', fn (Tenant $tenant) => view('payments::tenant.withdrawal', ['tenant' => $tenant]))
        ->name('withdrawals');
});
