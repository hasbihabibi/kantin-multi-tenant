<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Services\ProcessPaymentWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QrisWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessPaymentWebhook $processor): JsonResponse
    {
        $result = $processor->handle(
            rawBody: $request->getContent(),
            signature: $request->header('X-Qris-Signature'),
        );

        return response()->json(['status' => $result['status']], $result['code']);
    }
}
