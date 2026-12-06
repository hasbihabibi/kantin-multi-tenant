<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ordering\Realtime\CustomerChannelUser;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

final class CustomerBroadcastAuthController extends Controller
{
    public function __invoke(Request $request, ResolveCustomerSession $sessions): mixed
    {
        $session = $sessions->current($request);
        abort_if($session === null, 403);

        $request->setUserResolver(fn (): CustomerChannelUser => new CustomerChannelUser((string) $session->id));

        return Broadcast::auth($request);
    }
}
