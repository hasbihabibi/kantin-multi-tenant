<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

final class WithdrawalException extends RuntimeException
{
    public static function minimumAmount(int $min): self
    {
        return new self('Minimal penarikan adalah Rp'.number_format($min, 0, ',', '.').'.');
    }

    public static function insufficientBalance(): self
    {
        return new self('Saldo tersedia tidak mencukupi untuk penarikan ini.');
    }

    public static function invalidState(string $status): self
    {
        return new self("Penarikan berstatus {$status} tidak dapat diproses lagi.");
    }

    public static function rejectionReasonRequired(): self
    {
        return new self('Alasan penolakan wajib diisi.');
    }
}
