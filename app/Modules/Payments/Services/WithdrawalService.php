<?php

namespace App\Modules\Payments\Services;

use App\Models\Tenant;
use App\Models\TenantBalance;
use App\Models\User;
use App\Models\Withdrawal;
use App\Modules\Admin\Services\AuditLogger;
use App\Modules\Payments\Exceptions\WithdrawalException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WithdrawalService
{
    public const MIN_AMOUNT = 10000;

    public function __construct(private AuditLogger $audit) {}

    /** @param array{bank_name: string, account_number: string, account_holder: string} $bank */
    public function request(Tenant $tenant, User $actor, int $amount, array $bank): Withdrawal
    {
        if ($amount < self::MIN_AMOUNT) {
            throw WithdrawalException::minimumAmount(self::MIN_AMOUNT);
        }

        return DB::transaction(function () use ($tenant, $actor, $amount, $bank): Withdrawal {
            $balance = TenantBalance::query()->lockForUpdate()->find($tenant->id);
            if ($balance === null || (int) $balance->available_amount < $amount) {
                throw WithdrawalException::insufficientBalance();
            }

            $withdrawal = new Withdrawal;
            $withdrawal->forceFill([
                'tenant_id' => $tenant->id,
                'requested_by' => $actor->id,
                'reference' => 'WD-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'idempotency_key' => (string) Str::uuid(),
                'amount' => $amount,
                'status' => 'pending',
                'bank_snapshot' => $bank,
            ])->save();

            DB::table('tenant_balances')->where('tenant_id', $tenant->id)->update([
                'available_amount' => DB::raw("available_amount - {$amount}"),
                'held_amount' => DB::raw("held_amount + {$amount}"),
                'updated_at' => now(),
            ]);

            $this->ledger($withdrawal, 'withdrawal_hold', -$amount, $amount, 'hold');

            $this->audit->record('withdrawal', $withdrawal->id, 'requested', null, [
                'amount' => $amount,
                'reference' => $withdrawal->reference,
            ], $tenant->id, $tenant->canteen_id);

            return $withdrawal;
        });
    }

    public function markPaid(Withdrawal $withdrawal, User $admin, string $transferReference): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $admin, $transferReference): Withdrawal {
            $locked = Withdrawal::query()->withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($withdrawal->id);
            if ($locked->status !== 'pending') {
                throw WithdrawalException::invalidState((string) $locked->status);
            }

            $amount = (int) $locked->amount;
            $locked->forceFill([
                'status' => 'paid',
                'transfer_reference' => trim($transferReference),
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ])->save();

            DB::table('tenant_balances')->where('tenant_id', $locked->tenant_id)->update([
                'held_amount' => DB::raw("held_amount - {$amount}"),
                'updated_at' => now(),
            ]);

            $this->ledger($locked, 'withdrawal_payout', 0, -$amount, 'payout');

            $this->audit->record('withdrawal', $locked->id, 'paid', ['status' => 'pending'], [
                'status' => 'paid',
                'transfer_reference' => $locked->transfer_reference,
            ], (int) $locked->tenant_id);

            return $locked;
        });
    }

    public function reject(Withdrawal $withdrawal, User $admin, string $reason): Withdrawal
    {
        if (trim($reason) === '') {
            throw WithdrawalException::rejectionReasonRequired();
        }

        return DB::transaction(function () use ($withdrawal, $admin, $reason): Withdrawal {
            $locked = Withdrawal::query()->withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($withdrawal->id);
            if ($locked->status !== 'pending') {
                throw WithdrawalException::invalidState((string) $locked->status);
            }

            $amount = (int) $locked->amount;
            $locked->forceFill([
                'status' => 'rejected',
                'rejection_reason' => trim($reason),
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ])->save();

            DB::table('tenant_balances')->where('tenant_id', $locked->tenant_id)->update([
                'available_amount' => DB::raw("available_amount + {$amount}"),
                'held_amount' => DB::raw("held_amount - {$amount}"),
                'updated_at' => now(),
            ]);

            $this->ledger($locked, 'withdrawal_release', $amount, -$amount, 'release');

            $this->audit->record('withdrawal', $locked->id, 'rejected', ['status' => 'pending'], [
                'status' => 'rejected',
                'reason' => $locked->rejection_reason,
            ], (int) $locked->tenant_id);

            return $locked;
        });
    }

    private function ledger(Withdrawal $withdrawal, string $type, int $availableDelta, int $heldDelta, string $suffix): void
    {
        DB::table('ledger_entries')->insertOrIgnore([
            'tenant_id' => $withdrawal->tenant_id,
            'order_id' => null,
            'payment_id' => null,
            'withdrawal_id' => $withdrawal->id,
            'idempotency_key' => 'wd:'.$withdrawal->id.':'.$suffix,
            'type' => $type,
            'available_delta' => $availableDelta,
            'held_delta' => $heldDelta,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
