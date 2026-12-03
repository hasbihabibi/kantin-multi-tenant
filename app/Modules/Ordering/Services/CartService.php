<?php

namespace App\Modules\Ordering\Services;

use App\Models\Canteen;
use App\Models\CustomerSession;
use App\Models\Menu;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Modules\Ordering\Data\CartLine;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Exceptions\CartException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Redis;

final class CartService
{
    private const KEY_PREFIX = 'cart:';

    private const MAX_QTY_PER_LINE = 20;

    private const MAX_LINES = 50;

    private const FALLBACK_TTL_SECONDS = 14400;

    public const NOTE_MAX_LENGTH = 200;

    /**
     * @param  list<int>  $modifierOptionIds
     */
    public function add(CustomerSession $session, int $menuId, int $quantity = 1, array $modifierOptionIds = [], ?string $note = null): void
    {
        if ($quantity < 1) {
            throw CartException::invalidQuantity();
        }

        $menu = $this->orderableMenu($session, $menuId);
        if ($menu === null) {
            throw $this->menuExistsInCanteen($session, $menuId)
                ? CartException::soldOut()
                : CartException::menuNotOrderable();
        }

        $modifierIds = $this->normalizeModifierIds($modifierOptionIds);
        $options = $this->validModifierOptions($menu, $modifierIds);
        $this->assertSelectionRules($menu, $options);
        $note = $this->sanitizeNote($note);

        $lineKey = $this->lineKey($menuId, $modifierIds, $note);
        $items = $this->load($session);

        $existingQty = isset($items[$lineKey]) ? (int) $items[$lineKey]['quantity'] : 0;
        $newQty = min($existingQty + $quantity, self::MAX_QTY_PER_LINE);

        if (! isset($items[$lineKey]) && count($items) >= self::MAX_LINES) {
            throw CartException::tooManyLines();
        }

        $modifierTotal = $options->sum('price_delta');
        $items[$lineKey] = [
            'line_key' => $lineKey,
            'menu_id' => $menu->id,
            'tenant_id' => $menu->tenant_id,
            'quantity' => $newQty,
            'modifier_option_ids' => $modifierIds,
            'note' => $note,
            'price_at_add' => (int) $menu->base_price + (int) $modifierTotal,
            'name_at_add' => (string) $menu->name,
            'tenant_name_at_add' => (string) $menu->tenant->display_name,
        ];

        $this->persist($session, $items);
    }

    /**
     * @return Collection<int, ModifierGroup>
     */
    public function modifierGroupsFor(CustomerSession $session, int $menuId): Collection
    {
        $menu = $this->orderableMenu($session, $menuId);

        /** @var Collection<int, ModifierGroup> $groups */
        $groups = $menu === null
            ? ModifierGroup::query()->whereRaw('1 = 0')->get()
            : $menu->modifierGroups()
                ->withoutGlobalScope('tenant')
                ->where('modifier_groups.tenant_id', $menu->tenant_id)
                ->where('modifier_groups.is_active', true)
                ->with(['options' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('price_delta')->orderBy('id')])
                ->get();

        return $groups;
    }

    public function setQuantity(CustomerSession $session, string $lineKey, int $quantity): void
    {
        $items = $this->load($session);
        if (! isset($items[$lineKey])) {
            return;
        }

        if ($quantity < 1) {
            unset($items[$lineKey]);
        } else {
            $items[$lineKey]['quantity'] = min($quantity, self::MAX_QTY_PER_LINE);
        }

        $this->persist($session, $items);
    }

    public function remove(CustomerSession $session, string $lineKey): void
    {
        $items = $this->load($session);
        if (! isset($items[$lineKey])) {
            return;
        }

        unset($items[$lineKey]);
        $this->persist($session, $items);
    }

    public function clear(CustomerSession $session): void
    {
        Redis::del($this->key($session));
    }

    public function view(CustomerSession $session): CartView
    {
        $items = $this->load($session);
        if ($items === []) {
            return new CartView([], 0, 0, false);
        }

        $canteen = Canteen::query()->find($session->canteen_id);
        $menus = Menu::query()
            ->withoutGlobalScope('tenant')
            ->with('tenant:id,display_name,status,canteen_id')
            ->whereIn('id', array_column($items, 'menu_id'))
            ->get()
            ->keyBy('id');

        $lines = [];
        $subtotal = 0;
        $totalQuantity = 0;
        $blocking = false;

        foreach ($items as $item) {
            $line = $this->revalidateLine($session, $item, $menus->get($item['menu_id']));
            $lines[] = $line;
            $totalQuantity += $line->quantity;

            if ($line->available) {
                $subtotal += $line->lineTotal;
            } else {
                $blocking = true;
            }
        }

        [$taxAmount, $serviceFeeAmount] = $this->chargesFor($lines, $canteen);

        return new CartView($lines, $subtotal, $totalQuantity, $blocking, $taxAmount, $serviceFeeAmount);
    }

    /**
     * @param  list<CartLine>  $lines
     * @return array{0: int, 1: int}
     */
    private function chargesFor(array $lines, ?Canteen $canteen): array
    {
        if ($canteen === null) {
            return [0, 0];
        }

        $subtotals = [];
        foreach ($lines as $line) {
            if ($line->available) {
                $subtotals[$line->tenantId] = ($subtotals[$line->tenantId] ?? 0) + $line->lineTotal;
            }
        }

        $tax = 0;
        $fee = 0;
        foreach ($subtotals as $tenantSubtotal) {
            $tax += (int) round($tenantSubtotal * (float) $canteen->tax_rate);
            $fee += (int) round($tenantSubtotal * (float) $canteen->service_fee_rate);
        }

        return [$tax, $fee];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function revalidateLine(CustomerSession $session, array $item, ?Menu $menu): CartLine
    {
        $quantity = (int) $item['quantity'];
        $issues = [];
        $available = true;

        $tenantActive = $menu !== null
            && $menu->tenant !== null
            && $menu->tenant->canteen_id === $session->canteen_id
            && $menu->tenant->status === 'active';

        if ($menu === null || ! $tenantActive || ! $menu->is_available) {
            $issues[] = 'menu_unavailable';
            $available = false;
        }

        $storedModifierIds = is_array($item['modifier_option_ids'] ?? null) ? $item['modifier_option_ids'] : [];
        $modifierIds = $this->normalizeModifierIds($storedModifierIds);
        $options = $modifierIds === [] || $menu === null
            ? collect()
            : ModifierOption::query()
                ->withoutGlobalScope('tenant')
                ->with('group:id,name')
                ->where('tenant_id', $menu->tenant_id)
                ->whereIn('id', $modifierIds)
                ->get();

        if (count($options) !== count($modifierIds) || $options->contains(fn (ModifierOption $o): bool => ! $o->is_available)) {
            if ($modifierIds !== []) {
                $issues[] = 'modifier_unavailable';
                $available = false;
            }
        }

        $unitPrice = (int) ($menu->base_price ?? 0);
        $modifierTotal = (int) $options->sum('price_delta');

        if ($available && (int) $menu->stock_qty < $quantity) {
            $issues[] = 'insufficient_stock';
            $available = false;
        }

        if ($menu !== null && (int) $item['price_at_add'] !== $unitPrice + $modifierTotal) {
            $issues[] = 'price_changed';
        }

        $lineTotal = $available ? ($unitPrice + $modifierTotal) * $quantity : 0;

        return new CartLine(
            lineKey: (string) $item['line_key'],
            menuId: (int) $item['menu_id'],
            tenantId: (int) $item['tenant_id'],
            tenantName: $menu?->tenant->display_name ?? (string) $item['tenant_name_at_add'],
            name: $menu->name ?? (string) $item['name_at_add'],
            quantity: $quantity,
            unitPrice: $unitPrice,
            priceAtAdd: (int) $item['price_at_add'],
            prepMinutes: (int) ($menu->prep_minutes ?? 0),
            modifiers: array_values($options->map(fn (ModifierOption $o): array => [
                'id' => $o->id,
                'group_id' => (int) $o->group_id,
                'group_name' => (string) $o->group->name,
                'name' => (string) $o->name,
                'price_delta' => (int) $o->price_delta,
            ])->all()),
            modifierTotal: $modifierTotal,
            lineTotal: $lineTotal,
            available: $available,
            issues: $issues,
            note: isset($item['note']) && is_string($item['note']) ? $item['note'] : null,
        );
    }

    private function orderableMenu(CustomerSession $session, int $menuId): ?Menu
    {
        return Menu::query()
            ->withoutGlobalScope('tenant')
            ->with('tenant:id,display_name,status,canteen_id')
            ->where('id', $menuId)
            ->where('is_available', true)
            ->where('stock_qty', '>', 0)
            ->whereHas('tenant', function ($query) use ($session): void {
                $query->where('canteen_id', $session->canteen_id)->where('status', 'active');
            })
            ->first();
    }

    private function menuExistsInCanteen(CustomerSession $session, int $menuId): bool
    {
        return Menu::query()
            ->withoutGlobalScope('tenant')
            ->where('id', $menuId)
            ->whereHas('tenant', function ($query) use ($session): void {
                $query->where('canteen_id', $session->canteen_id)->where('status', 'active');
            })
            ->exists();
    }

    /**
     * @param  Collection<int, ModifierOption>  $options
     */
    private function assertSelectionRules(Menu $menu, Collection $options): void
    {
        $groups = $menu->modifierGroups()
            ->withoutGlobalScope('tenant')
            ->where('modifier_groups.tenant_id', $menu->tenant_id)
            ->where('modifier_groups.is_active', true)
            ->get()
            ->keyBy('id');

        foreach ($options as $option) {
            if (! $groups->has($option->group_id)) {
                throw CartException::modifierNotOrderable();
            }
        }

        $counts = $options->countBy('group_id');
        foreach ($groups as $group) {
            $count = (int) $counts->get($group->id, 0);
            if ($count < $group->min_select) {
                throw CartException::modifierRequired($group->name, $group->min_select);
            }
            if ($count > $group->max_select) {
                throw CartException::modifierTooMany($group->name, $group->max_select);
            }
        }
    }

    private function sanitizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($note)));
        if (mb_strlen($clean) > self::NOTE_MAX_LENGTH) {
            throw CartException::noteTooLong(self::NOTE_MAX_LENGTH);
        }

        return $clean === '' ? null : $clean;
    }

    /**
     * @param  list<int>  $modifierIds
     * @return Collection<int, ModifierOption>
     */
    private function validModifierOptions(Menu $menu, array $modifierIds): Collection
    {
        if ($modifierIds === []) {
            /** @var Collection<int, ModifierOption> $empty */
            $empty = ModifierOption::query()->whereRaw('1 = 0')->get();

            return $empty;
        }

        $options = ModifierOption::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $menu->tenant_id)
            ->where('is_available', true)
            ->whereIn('id', $modifierIds)
            ->get();

        if (count($options) !== count($modifierIds)) {
            throw CartException::modifierNotOrderable();
        }

        return $options;
    }

    /**
     * @param  list<int>  $modifierIds
     */
    private function lineKey(int $menuId, array $modifierIds, ?string $note = null): string
    {
        return substr(hash('sha256', $menuId.'|'.implode(',', $modifierIds).'|'.($note ?? '')), 0, 24);
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function normalizeModifierIds(array $ids): array
    {
        $normalized = array_values(array_unique(array_map('intval', $ids)));
        sort($normalized);

        return $normalized;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function load(CustomerSession $session): array
    {
        $raw = Redis::get($this->key($session));
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
            return [];
        }

        $items = [];
        foreach ($decoded['items'] as $item) {
            if (is_array($item) && isset($item['line_key'])) {
                $items[(string) $item['line_key']] = $item;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, array<string, mixed>>  $items
     */
    private function persist(CustomerSession $session, array $items): void
    {
        if ($items === []) {
            Redis::del($this->key($session));

            return;
        }

        $payload = json_encode(['items' => array_values($items)], JSON_THROW_ON_ERROR);
        Redis::setex($this->key($session), $this->ttlSeconds($session), $payload);
    }

    private function ttlSeconds(CustomerSession $session): int
    {
        if ($session->expires_at !== null) {
            $remaining = now()->diffInSeconds($session->expires_at, false);
            if ($remaining > 0) {
                return (int) $remaining;
            }
        }

        return self::FALLBACK_TTL_SECONDS;
    }

    private function key(CustomerSession $session): string
    {
        return self::KEY_PREFIX.$session->getKey();
    }
}
