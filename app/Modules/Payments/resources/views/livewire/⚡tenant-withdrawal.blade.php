<?php

use App\Models\Tenant;
use App\Models\TenantBalance;
use App\Models\UserTenantRole;
use App\Models\Withdrawal;
use App\Modules\Payments\Exceptions\WithdrawalException;
use App\Modules\Payments\Services\WithdrawalService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $tenantId = 0;
    public int $amount = 0;
    public string $bankName = '';
    public string $accountNumber = '';
    public string $accountHolder = '';
    public string $statusMessage = '';

    public function mount(int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function booted(): void
    {
        $user = Auth::user();
        $isMember = $user !== null && UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $this->tenantId)
            ->exists();

        abort_unless($isMember, 403);
        app(TenantContext::class)->set(Tenant::query()->findOrFail($this->tenantId));
    }

    #[Computed]
    public function balance(): ?TenantBalance
    {
        return TenantBalance::query()->find($this->tenantId);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Withdrawal> */
    #[Computed]
    public function history()
    {
        return Withdrawal::query()->latest('id')->limit(20)->get();
    }

    public function submit(): void
    {
        $this->validate([
            'amount' => ['required', 'integer', 'min:'.WithdrawalService::MIN_AMOUNT],
            'bankName' => ['required', 'string', 'max:50'],
            'accountNumber' => ['required', 'string', 'max:40'],
            'accountHolder' => ['required', 'string', 'max:80'],
        ]);

        try {
            app(WithdrawalService::class)->request(
                Tenant::query()->findOrFail($this->tenantId),
                Auth::user(),
                $this->amount,
                [
                    'bank_name' => trim($this->bankName),
                    'account_number' => trim($this->accountNumber),
                    'account_holder' => trim($this->accountHolder),
                ]
            );
            $this->reset(['amount', 'bankName', 'accountNumber', 'accountHolder']);
            $this->statusMessage = 'Permintaan pencairan berhasil diajukan.';
        } catch (WithdrawalException $e) {
            $this->addError('amount', $e->getMessage());
        }

        unset($this->balance, $this->history);
    }
};
?>

@php($rupiah = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.'))
<div class="space-y-6">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-zinc-200 p-4 dark:border-zinc-800">
            <p class="text-xs text-zinc-500">Saldo Tersedia</p>
            <p class="text-2xl font-bold">{{ $rupiah((int) ($this->balance?->available_amount ?? 0)) }}</p>
        </div>
        <div class="rounded-2xl border border-zinc-200 p-4 dark:border-zinc-800">
            <p class="text-xs text-zinc-500">Saldo Ditahan (Menunggu Transfer)</p>
            <p class="text-2xl font-bold">{{ $rupiah((int) ($this->balance?->held_amount ?? 0)) }}</p>
        </div>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-lg bg-green-100 px-4 py-2 text-sm font-medium text-green-800" role="status">{{ $statusMessage }}</div>
    @endif

    <form wire:submit="submit" class="max-w-lg space-y-3 rounded-2xl border border-zinc-200 p-4 dark:border-zinc-800">
        <h2 class="font-semibold">Ajukan Pencairan Dana</h2>
        <div>
            <label for="amount" class="block text-sm font-medium">Nominal (Rp)</label>
            <input id="amount" type="number" wire:model="amount" min="10000" class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-zinc-900" />
            @error('amount')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label for="bankName" class="block text-sm font-medium">Bank</label>
                <input id="bankName" type="text" wire:model="bankName" placeholder="BCA / BRI / Mandiri" class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-zinc-900" />
            </div>
            <div>
                <label for="accountNumber" class="block text-sm font-medium">No. Rekening</label>
                <input id="accountNumber" type="text" wire:model="accountNumber" class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-zinc-900" />
            </div>
        </div>
        <div>
            <label for="accountHolder" class="block text-sm font-medium">Nama Pemilik Rekening</label>
            <input id="accountHolder" type="text" wire:model="accountHolder" class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-zinc-900" />
        </div>
        <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-semibold text-white dark:bg-white dark:text-zinc-900">Ajukan Pencairan</button>
    </form>

    <div class="rounded-2xl border border-zinc-200 p-4 dark:border-zinc-800">
        <h2 class="mb-3 font-semibold">Riwayat Pencairan</h2>
        <div class="space-y-2 text-sm">
            @forelse ($this->history as $item)
                <div class="flex items-center justify-between border-b border-zinc-100 pb-2 dark:border-zinc-800">
                    <div>
                        <p class="font-semibold">{{ $item->reference }} · {{ $rupiah($item->amount) }}</p>
                        <p class="text-xs text-zinc-500">{{ $item->bank_snapshot['bank_name'] ?? '' }} — {{ $item->bank_snapshot['account_number'] ?? '' }}</p>
                    </div>
                    <span class="rounded px-2 py-0.5 text-xs font-bold uppercase">{{ $item->status }}</span>
                </div>
            @empty
                <p class="text-zinc-500">Belum ada riwayat pencairan.</p>
            @endforelse
        </div>
    </div>
</div>