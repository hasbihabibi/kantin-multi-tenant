<?php

namespace App\Modules\Kitchen\Exceptions;

use RuntimeException;

final class KitchenException extends RuntimeException
{
    public static function invalidTransition(string $from, string $to): self
    {
        return new self("Transisi status tidak sah: {$from} → {$to}.");
    }

    public static function cancelReasonRequired(): self
    {
        return new self('Pilih alasan pembatalan.');
    }
}
