<?php

namespace App\Modules\Ordering\Realtime;

final readonly class CustomerChannelUser
{
    public function __construct(public string $customerSessionId) {}

    public function getAuthIdentifier(): string
    {
        return 'customer:'.$this->customerSessionId;
    }
}
