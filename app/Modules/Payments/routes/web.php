<?php

use App\Modules\Payments\Http\Controllers\QrisWebhookController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::web(function (): void {
    Route::post('/webhooks/qris', QrisWebhookController::class)
        ->middleware('throttle:qris-webhook')
        ->name('webhooks.qris');
});
