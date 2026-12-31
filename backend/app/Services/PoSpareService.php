<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\PoMissingClosure;
use App\Models\PoSpareBinding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PoSpareService
{
    public function __construct(private readonly PoReconciliationService $reconciliation) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function available(User $user, CustomerPo $po): array
    {
        $po->loadMissing('items');

        $summary = $this->reconciliation->summary($po);
        $lines = collect($summary['lines'])->keyBy('customer_po_item_id');

        return $po->items->map(function (CustomerPoItem $item) use ($user, $po, $lines): array {
            $line = $lines->get($item->id, []);
            $remaining = (float) ($line['open_missing_qty'] ?? $line['missing_qty'] ?? 0);
            $spares = $this->spareQuery($user, $item, $po)
                ->with(['location:id,name,city,state,address', 'project:id,name', 'productType:id,name', 'customer:id,name'])
                ->orderBy('serial_number')
                ->orderBy('id')
                ->get()
                ->map(fn (Asset $asset): array => [
                    'id' => $asset->id,
                    'asset_code' => $asset->asset_code,
                    'serial_number' => $asset->serial_number,
                    'mac_address' => $asset->mac_address,
                    'warranty_start' => $asset->warranty_start?->toDateString(),
                    'warranty_end' => $asset->warranty_end?->toDateString(),
                    'usage_status' => $asset->usage_status,
                    'ownership' => $asset->ownership,
                    'location' => $asset->location?->displayLabel(),
                    'project' => $asset->project?->name,
                    'product' => $asset->productType?->name,
                    'customer' => $asset->customer?->name,
                ])
                ->values()
                ->all();

            return [
                'customer_po_item_id' => $item->id,
                'product_type_id' => $item->product_type_id,
                'remaining_qty' => $remaining,
                'spare_count' => count($spares),
                'spares' => $spares,
            ];
        })->values()->all();
    }

    public function spareCount(User $user): int
    {
        return Asset::query()
            ->visibleTo($user)
            ->where('usage_status', 'spare')
            ->count();
    }

    /**
     * @param  list<int>  $assetIds
     * @return array<string, mixed>
     */
    public function bind(User $user, CustomerPo $po, int $itemId, array $assetIds, ?int $locationId): array
    {
        $po->loadMissing('items');
        $item = $po->items->firstWhere('id', $itemId);
        if (! $item) {
            throw ValidationException::withMessages([
                'customer_po_item_id' => 'Select a part code on this PO.',
            ]);
        }

        $assetIds = array_values(array_unique(array_map('intval', $assetIds)));
        if ($assetIds === []) {
            throw ValidationException::withMessages([
                'asset_ids' => 'Select a spare serial number.',
            ]);
        }

        return DB::transaction(function () use ($user, $po, $item, $assetIds, $locationId): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->reconciliation->originalQuantities($locked);
            $line = collect($this->reconciliation->summary($locked)['lines'])->firstWhere('customer_po_item_id', $item->id);
            $remaining = (float) ($line['open_missing_qty'] ?? $line['missing_qty'] ?? 0);
            if (count($assetIds) - $remaining > 0.00001) {
                throw ValidationException::withMessages([
                    'asset_ids' => $remaining <= 0
                        ? 'This part code is already covered. Spare serials are only used for the remaining PO quantity.'
                        : 'Bind only '.$this->qtyLabel($remaining).' spare serial'.($remaining == 1.0 ? '' : 's').' for the remaining PO quantity.',
                ]);
            }

            foreach ($assetIds as $assetId) {
                $asset = Asset::query()->visibleTo($user)->whereKey($assetId)->lockForUpdate()->first();
                if (! $asset || $asset->usage_status !== 'spare') {
                    throw ValidationException::withMessages([
                        'asset_ids' => 'That serial is not an available NST spare.',
                    ]);
                }
                if ((int) $asset->product_type_id !== (int) $item->product_type_id) {
                    throw ValidationException::withMessages([
                        'asset_ids' => 'That spare is a different part code.',
                    ]);
                }
                if ($this->belongsToPo($asset, $locked)) {
                    throw ValidationException::withMessages([
                        'asset_ids' => 'That spare is already on this PO.',
                    ]);
                }
                if (PoSpareBinding::query()->where('asset_id', $asset->id)->exists()) {
                    throw ValidationException::withMessages([
                        'asset_ids' => 'That spare is already bound to a PO.',
                    ]);
                }

                PoSpareBinding::query()->create([
                    'asset_id' => $asset->id,
                    'customer_po_id' => $locked->id,
                    'customer_po_item_id' => $item->id,
                    'origin_project_id' => $asset->project_id,
                    'origin_customer_id' => $asset->customer_id,
                    'origin_location_id' => $asset->location_id,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);

                $asset->forceFill([
                    'project_id' => $locked->project_id,
                    'customer_id' => $locked->end_customer_id,
                    'location_id' => $locationId ?: $asset->location_id,
                    'usage_status' => 'installed',
                    'ownership' => 'nst',
                    'updated_by' => $user->id,
                ])->save();
            }

            $this->reopenAndClamp($locked, $item);
            $this->reconciliation->assertOriginalQuantities($locked, $original);

            return $this->reconciliation->summary($locked->fresh());
        });
    }

    public function unbind(User $user, CustomerPo $po, int $assetId): array
    {
        return DB::transaction(function () use ($user, $po, $assetId): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->reconciliation->originalQuantities($locked);
            $binding = PoSpareBinding::query()
                ->where('customer_po_id', $locked->id)
                ->where('asset_id', $assetId)
                ->lockForUpdate()
                ->first();
            if (! $binding) {
                throw ValidationException::withMessages([
                    'asset_id' => 'That spare is not bound to this PO.',
                ]);
            }

            $asset = Asset::query()->whereKey($assetId)->lockForUpdate()->firstOrFail();
            $this->release($asset, $binding, $user);
            $item = $locked->items()->whereKey($binding->customer_po_item_id)->first();
            $this->reopenAndClamp($locked, $item);
            $this->reconciliation->assertOriginalQuantities($locked, $original);

            return $this->reconciliation->summary($locked->fresh());
        });
    }

    /**
     * @param  list<array{asset_id: int, usage_status: string}>  $rows
     */
    public function mark(User $user, CustomerPo $po, array $rows): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages([
                'rows' => 'Select installed or spare for a saved serial.',
            ]);
        }

        return DB::transaction(function () use ($user, $po, $rows): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $locked->load('items');
            $original = $this->reconciliation->originalQuantities($locked);

            foreach ($rows as $row) {
                $status = $row['usage_status'] ?? null;
                if (! in_array($status, ['installed', 'spare'], true)) {
                    throw ValidationException::withMessages([
                        'rows' => 'Mark the serial as installed or spare.',
                    ]);
                }

                $asset = Asset::query()->visibleTo($user)->whereKey((int) $row['asset_id'])->lockForUpdate()->first();
                if (! $asset || ! $this->belongsToPo($asset, $locked)) {
                    throw ValidationException::withMessages([
                        'rows' => 'That serial is not on this Incoming Assets sheet.',
                    ]);
                }

                $binding = PoSpareBinding::query()->where('asset_id', $asset->id)->first();
                if ($status === 'spare' && $binding && (int) $binding->customer_po_id === (int) $locked->id) {
                    $item = $locked->items()->whereKey($binding->customer_po_item_id)->first();
                    $this->release($asset, $binding, $user);
                    $this->reopenAndClamp($locked, $item);

                    continue;
                }

                $asset->forceFill([
                    'usage_status' => $status,
                    'ownership' => $this->ownershipAfterMark($asset, $locked, $status, $binding),
                    'installation_date' => $status === 'installed' ? ($asset->installation_date?->toDateString() ?? now()->toDateString()) : $asset->installation_date,
                    'updated_by' => $user->id,
                ])->save();
            }

            $this->reconciliation->assertOriginalQuantities($locked, $original);

            return ['marked' => count($rows)];
        });
    }

    public function releaseExcess(User $user, CustomerPo $po): void
    {
        DB::transaction(function () use ($user, $po): void {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $locked->load('items');
            $original = $this->reconciliation->originalQuantities($locked);
            $summary = $this->reconciliation->summary($locked);
            $lines = collect($summary['lines'])->keyBy('customer_po_item_id');

            foreach ($locked->items as $item) {
                $line = $lines->get($item->id, []);
                $needed = max((float) ($item->qty) - (float) ($line['received_qty'] ?? 0), 0);
                $bindings = PoSpareBinding::query()
                    ->where('customer_po_id', $locked->id)
                    ->where('customer_po_item_id', $item->id)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();
                $excess = $bindings->count() - (int) floor($needed + 0.00001);
                if ($excess <= 0) {
                    continue;
                }

                foreach ($bindings->take($excess) as $binding) {
                    $asset = Asset::query()->whereKey($binding->asset_id)->lockForUpdate()->first();
                    if (! $asset) {
                        $binding->delete();

                        continue;
                    }
                    $this->release($asset, $binding, $user);
                }
                $this->reopenAndClamp($locked, $item);
            }

            $this->reconciliation->assertOriginalQuantities($locked, $original);
        });
    }

    public function belongsToPo(Asset $asset, CustomerPo $po): bool
    {
        $binding = $asset->relationLoaded('spareBinding') ? $asset->spareBinding : $asset->spareBinding()->first();
        if ($binding) {
            return (int) $binding->customer_po_id === (int) $po->id;
        }

        return (int) $asset->customer_po_id === (int) $po->id;
    }

    private function spareQuery(User $user, CustomerPoItem $item, CustomerPo $po)
    {
        return Asset::query()
            ->visibleTo($user)
            ->where('usage_status', 'spare')
            ->where('product_type_id', $item->product_type_id)
            ->whereDoesntHave('spareBinding')
            ->where(function ($query) use ($po): void {
                $query->whereNull('customer_po_id')->orWhere('customer_po_id', '!=', $po->id);
            });
    }

    private function release(Asset $asset, PoSpareBinding $binding, User $user): void
    {
        $restore = [
            'project_id' => $binding->origin_project_id,
            'customer_id' => $binding->origin_customer_id,
            'usage_status' => 'spare',
            'ownership' => 'nst',
            'updated_by' => $user->id,
        ];

        $restore['location_id'] = $binding->origin_location_id;

        $asset->forceFill($restore)->save();
        $binding->delete();
    }

    private function ownershipAfterMark(Asset $asset, CustomerPo $po, string $status, ?PoSpareBinding $binding): string
    {
        if ($status === 'spare' || $binding) {
            return 'nst';
        }
        if (! $asset->customer_po_item_id) {
            return 'nst';
        }

        $item = $po->items->firstWhere('id', $asset->customer_po_item_id);
        $ordered = $item ? (int) floor(((float) $item->qty) + 0.00001) : 0;
        if ($ordered > 0 && (int) $asset->po_unit_index > $ordered) {
            return 'nst';
        }

        return 'customer';
    }

    private function qtyLabel(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
    }

    private function reopenAndClamp(CustomerPo $po, ?CustomerPoItem $item): void
    {
        if ($po->reconciliation_confirmed_at) {
            $po->forceFill([
                'reconciliation_confirmed_at' => null,
                'reconciliation_confirmed_by' => null,
            ])->save();
        }

        if (! $item) {
            return;
        }

        $summary = $this->reconciliation->summary($po->fresh(['items']));
        $line = collect($summary['lines'])->firstWhere('customer_po_item_id', $item->id);
        $missing = (float) ($line['missing_qty'] ?? 0);
        $closure = PoMissingClosure::query()->where('customer_po_item_id', $item->id)->first();
        if (! $closure) {
            return;
        }
        if ($missing <= 0) {
            $closure->delete();

            return;
        }
        if ((float) $closure->closed_qty > $missing) {
            $closure->closed_qty = $missing;
            $closure->save();
        }
    }
}
