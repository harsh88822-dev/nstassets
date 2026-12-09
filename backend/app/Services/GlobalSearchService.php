<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetRma;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\EquipmentModel;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class GlobalSearchService
{
    /**
     * @return array{query: string, total: int, groups: list<array{key: string, label: string, items: list<array<string, mixed>>}>}
     */
    public function search(User $actor, string $query, int $perGroup = 8): array
    {
        $term = trim($query);
        if (mb_strlen($term) < 2) {
            return [
                'query' => $term,
                'total' => 0,
                'groups' => [],
            ];
        }

        $like = '%'.$term.'%';
        $groups = [];

        if ($actor->hasPermission('assets', 'view')) {
            $items = Asset::query()
                ->visibleTo($actor)
                ->with(['productType:id,name,product_number', 'project:id,name,code', 'location:id,name'])
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('asset_code', 'like', $like)
                        ->orWhere('serial_number', 'like', $like)
                        ->orWhere('original_serial_number', 'like', $like)
                        ->orWhere('hostname', 'like', $like)
                        ->orWhere('ip_address', 'like', $like)
                        ->orWhere('mac_address', 'like', $like)
                        ->orWhere('qr_reference', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('productType', fn (Builder $product) => $product->where('name', 'like', $like)->orWhere('product_number', 'like', $like))
                        ->orWhereHas('project', fn (Builder $project) => $project->where('name', 'like', $like)->orWhere('code', 'like', $like))
                        ->orWhereHas('location', fn (Builder $location) => $location->where('name', 'like', $like));
                })
                ->orderByDesc('id')
                ->limit($perGroup)
                ->get()
                ->map(fn (Asset $asset): array => [
                    'id' => $asset->id,
                    'title' => $asset->asset_code,
                    'subtitle' => collect([
                        $asset->serial_number,
                        $asset->productType?->name,
                        $asset->project?->name,
                        $asset->location?->name,
                    ])->filter()->implode(' · '),
                    'href' => '/assets/'.$asset->id.'?view=1',
                    'badge' => 'Asset',
                ])
                ->values()
                ->all();

            if ($items !== []) {
                $groups[] = ['key' => 'assets', 'label' => 'Assets', 'items' => $items];
            }
        }

        if ($actor->hasPermission('projects', 'view')) {
            $items = Project::query()
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('description', 'like', $like);
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (Project $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => collect([$row->code, $row->status])->filter()->implode(' · '),
                    'href' => '/projects/'.$row->id.'?view=1',
                    'badge' => 'Project',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'projects', 'label' => 'Projects', 'items' => $items];
            }
        }

        if ($actor->hasPermission('products', 'view')) {
            $items = ProductType::query()
                ->with(['category:id,name', 'manufacturer:id,name', 'equipmentModel:id,name'])
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('product_number', 'like', $like)
                        ->orWhereHas('category', fn (Builder $q) => $q->where('name', 'like', $like))
                        ->orWhereHas('manufacturer', fn (Builder $q) => $q->where('name', 'like', $like))
                        ->orWhereHas('equipmentModel', fn (Builder $q) => $q->where('name', 'like', $like));
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (ProductType $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => collect([
                        $row->product_number,
                        $row->category?->name,
                        $row->manufacturer?->name,
                        $row->equipmentModel?->name,
                    ])->filter()->implode(' · '),
                    'href' => '/product-types/'.$row->id.'?view=1',
                    'badge' => 'Product',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'products', 'label' => 'Product types', 'items' => $items];
            }
        }

        if ($actor->hasPermission('categories', 'view')) {
            $items = Category::query()
                ->where('name', 'like', $like)
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (Category $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => ucfirst((string) $row->status),
                    'href' => '/categories/'.$row->id.'?view=1',
                    'badge' => 'Category',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'categories', 'label' => 'Categories', 'items' => $items];
            }
        }

        if ($actor->hasPermission('subcategories', 'view')) {
            $items = Subcategory::query()
                ->with('category:id,name')
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('category', fn (Builder $q) => $q->where('name', 'like', $like));
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (Subcategory $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => $row->category?->name ?? '',
                    'href' => '/subcategories/'.$row->id.'?view=1',
                    'badge' => 'Subcategory',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'subcategories', 'label' => 'Subcategories', 'items' => $items];
            }
        }

        if ($actor->hasPermission('manufacturers', 'view')) {
            $items = Manufacturer::query()
                ->where('name', 'like', $like)
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (Manufacturer $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => ucfirst((string) $row->status),
                    'href' => '/manufacturers/'.$row->id.'?view=1',
                    'badge' => 'Brand',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'manufacturers', 'label' => 'Brands', 'items' => $items];
            }
        }

        if ($actor->hasPermission('models', 'view')) {
            $items = EquipmentModel::query()
                ->with('manufacturer:id,name')
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('manufacturer', fn (Builder $q) => $q->where('name', 'like', $like));
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (EquipmentModel $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => $row->manufacturer?->name ?? '',
                    'href' => '/models/'.$row->id.'?view=1',
                    'badge' => 'Model',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'models', 'label' => 'Models', 'items' => $items];
            }
        }

        if ($actor->hasPermission('locations', 'view')) {
            $items = Location::query()
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (Location $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => collect([$row->type, $row->code])->filter()->implode(' · '),
                    'href' => '/locations/'.$row->id.'?view=1',
                    'badge' => 'Location',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'locations', 'label' => 'Locations', 'items' => $items];
            }
        }

        if ($actor->hasPermission('customers', 'view')) {
            $items = Customer::query()
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (Customer $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => $row->code ?? '',
                    'href' => '/customers/'.$row->id.'?view=1',
                    'badge' => 'Customer',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'customers', 'label' => 'Customers', 'items' => $items];
            }
        }

        if ($actor->hasPermission('contracts', 'view')) {
            $items = Contract::query()
                ->with(['customer:id,name', 'project:id,name'])
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('contract_number', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('customer', fn (Builder $q) => $q->where('name', 'like', $like))
                        ->orWhereHas('project', fn (Builder $q) => $q->where('name', 'like', $like));
                })
                ->orderByDesc('id')
                ->limit($perGroup)
                ->get()
                ->map(fn (Contract $row): array => [
                    'id' => $row->id,
                    'title' => $row->contract_number ?: 'Contract #'.$row->id,
                    'subtitle' => collect([$row->customer?->name, $row->project?->name])->filter()->implode(' · '),
                    'href' => '/contracts/'.$row->id.'?view=1',
                    'badge' => 'Contract',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'contracts', 'label' => 'Contracts', 'items' => $items];
            }
        }

        if ($actor->hasPermission('rma', 'view')) {
            $items = AssetRma::query()
                ->with(['asset:id,asset_code', 'project:id,name'])
                ->whereHas('asset', fn (Builder $asset) => $asset->visibleTo($actor))
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('old_serial_number', 'like', $like)
                        ->orWhere('new_serial_number', 'like', $like)
                        ->orWhere('reason', 'like', $like)
                        ->orWhereHas('asset', fn (Builder $asset) => $asset->where('asset_code', 'like', $like));
                })
                ->latest('id')
                ->limit($perGroup)
                ->get()
                ->map(fn (AssetRma $row): array => [
                    'id' => $row->id,
                    'title' => ($row->asset?->asset_code ?? 'Asset').' · '.$row->old_serial_number.' → '.$row->new_serial_number,
                    'subtitle' => collect([$row->project?->name, $row->rma_date?->format('d/m/Y')])->filter()->implode(' · '),
                    'href' => $row->asset_id ? '/assets/'.$row->asset_id.'?view=1' : '/rma',
                    'badge' => 'RMA',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'rma', 'label' => 'RMA', 'items' => $items];
            }
        }

        if ($actor->hasPermission('users', 'view')) {
            $items = User::query()
                ->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)->orWhere('email', 'like', $like);
                })
                ->orderBy('name')
                ->limit($perGroup)
                ->get()
                ->map(fn (User $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => $row->email,
                    'href' => '/users/'.$row->id.'?view=1',
                    'badge' => 'User',
                ])
                ->values()
                ->all();
            if ($items !== []) {
                $groups[] = ['key' => 'users', 'label' => 'Users', 'items' => $items];
            }
        }

        $total = array_sum(array_map(fn (array $group): int => count($group['items']), $groups));

        return [
            'query' => $term,
            'total' => $total,
            'groups' => $groups,
        ];
    }
}
