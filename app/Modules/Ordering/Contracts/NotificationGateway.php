<?php

namespace App\Modules\Ordering\Contracts;

use App\Modules\Ordering\Exceptions\NotificationFailedException;

interface NotificationGateway
{
    /** @throws NotificationFailedException */
    public function send(string $whatsapp, string $message): string;

    public function channel(): string;
}
