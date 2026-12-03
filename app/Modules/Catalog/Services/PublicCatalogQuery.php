<?php

namespace App\Modules\Catalog\Services;

use App\Models\Canteen;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

final class PublicCatalogQuery
{
    public function forCanteen(Canteen $canteen): Collection
    {
        return Menu::query()
            ->withoutGlobalScope('tenant')
            ->where('is_available', true)
            ->whereHas('tenant', function ($query) use ($canteen): void {
                $query->where('canteen_id', $canteen->id)->where('status', 'active');
            })
            ->orderBy('name')
            ->get();
    }

    public function browse(Canteen $canteen, string $search = '', ?int $tenantId = null): LengthAwarePaginator
    {
        return Menu::query()
            ->withoutGlobalScope('tenant')
            ->sellable()
            ->whereHas('tenant', function ($query) use ($canteen): void {
                $query->where('canteen_id', $canteen->id)->where('status', 'active');
            })
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->with(['tenant:id,display_name', 'category:id,name'])
            ->orderBy('name')
            ->paginate(16)
            ->withQueryString();
    }

    public function browseAll(Canteen $canteen, string $search = '', ?int $tenantId = null, ?string $category = null): Collection
    {
        return Menu::query()
            ->withoutGlobalScope('tenant')
            ->whereHas('tenant', function ($query) use ($canteen): void {
                $query->where('canteen_id', $canteen->id)->where('status', 'active');
            })
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($category !== null && $category !== '', fn ($query) => $query->whereHas('category',
                fn ($q) => $q->withoutGlobalScope('tenant')->where('name', $category)))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('tenant', fn ($t) => $t->where('display_name', 'like', $like))
                        ->orWhereHas('category', fn ($c) => $c->withoutGlobalScope('tenant')->where('name', 'like', $like));
                });
            })
            ->with(['tenant:id,display_name,slug', 'category' => fn ($q) => $q->withoutGlobalScope('tenant')->select('id', 'name')])
            ->orderBy('tenant_id')->orderBy('name')
            ->get();
    }

    public function categoryNames(Canteen $canteen): SupportCollection
    {
        return MenuCategory::query()->withoutGlobalScope('tenant')
            ->whereHas('tenant', fn ($query) => $query->where('canteen_id', $canteen->id)->where('status', 'active'))
            ->orderBy('name')->distinct()->pluck('name');
    }

    public function activeTenants(Canteen $canteen): SupportCollection
    {
        return Tenant::query()
            ->where('canteen_id', $canteen->id)
            ->where('status', 'active')
            ->orderBy('display_name')
            ->get(['id', 'display_name']);
    }
}
