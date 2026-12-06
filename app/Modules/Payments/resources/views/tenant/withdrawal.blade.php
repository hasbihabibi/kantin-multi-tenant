<x-layouts.tenant title="Pencairan Dana — {{ $tenant->display_name }}">
    <h1 class="mb-4 text-xl font-semibold">Saldo &amp; Pencairan Dana</h1>
    <livewire:payments::tenant-withdrawal :tenant-id="$tenant->id" />
</x-layouts.tenant>