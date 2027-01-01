<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetStatus;
use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\PoAssetDraft;
use App\Models\PoReceiptEntry;
use App\Models\PoSpareBinding;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PoAssetEntryService
{
    public function __construct(
        private readonly AssetService $assets,
        private readonly PoReconciliationService $reconciliation,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function orders(User $user, int $projectId): array
    {
        return CustomerPo::query()
            ->visibleTo($user)
            ->where('project_id', $projectId)
            ->with('items')
            ->orderByDesc('id')
            ->get()
            ->map(function (CustomerPo $po): array {
                $units = $po->items->sum(fn (CustomerPoItem $item) => $this->unitCount($item));
                $saved = Asset::query()->where('customer_po_id', $po->id)->count();

                return [
                    'id' => $po->id,
                    'name' => $po->purchase_order_number ?: $po->po_number,
                    'po_number' => $po->po_number,
                    'purchase_order_number' => $po->purchase_order_number,
                    'unit_count' => $units,
                    'saved_count' => $saved,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function sheet(User $user, CustomerPo $po): array
    {
        $po->load(['items.category', 'items.subcategory', 'items.productType.manufacturer', 'items.productType.equipmentModel', 'project', 'endCustomer']);
        $draft = PoAssetDraft::query()
            ->where('user_id', $user->id)
            ->where('customer_po_id', $po->id)
            ->first();
        $draftRows = collect($draft?->payload['rows'] ?? [])->keyBy(
            fn (array $row) => $this->draftKey($row)
        );
        $saved = Asset::query()
            ->where('customer_po_id', $po->id)
            ->with(['spareBinding.customerPo', 'customerPo'])
            ->get()
            ->keyBy(fn (Asset $asset) => $this->savedKey($asset));
        $bound = PoSpareBinding::query()
            ->where('customer_po_id', $po->id)
            ->with(['asset.spareBinding.customerPo', 'asset.customerPo'])
            ->orderBy('id')
            ->get()
            ->groupBy('customer_po_item_id');

        $rows = [];
        foreach ($po->items as $item) {
            $units = $this->entryUnits($po, $item);
            for ($index = 1; $index <= $units; $index++) {
                $key = $item->id.':'.$index;
                $asset = $saved->get($key);
                $draftRow = $draftRows->get($key, []);
                $away = $asset?->spareBinding && (int) $asset->spareBinding->customer_po_id !== (int) $po->id;
                $rows[] = [
                    'row_key' => $item->id.'.'.$index,
                    'customer_po_item_id' => $item->id,
                    'unit_index' => $index,
                    'category' => $item->category?->name,
                    'subcategory' => $item->subcategory?->name,
                    'product' => $this->productName($item),
                    'product_type_id' => $item->product_type_id,
                    'ownership' => $asset?->ownership,
                    'usage_status' => $asset?->usage_status,
                    'bound_spare' => false,
                    'bound_away' => (bool) $away,
                    'bound_po_number' => $away ? $asset->spareBinding->customerPo?->displayNumber() : null,
                    'origin_po_number' => $asset?->customerPo?->displayNumber(),
                    'connected_po_number' => $away ? $asset->spareBinding->customerPo?->displayNumber() : null,
                    'active_passive' => $asset?->active_passive ?: ($item->active_passive ?: ($draftRow['active_passive'] ?? null)),
                    'active_passive_locked' => filled($item->active_passive) || $asset !== null,
                    'location_id' => $asset?->location_id ?? ($draftRow['location_id'] ?? null),
                    'serial_number' => $asset?->serial_number ?? ($draftRow['serial_number'] ?? null),
                    'mac_address' => $asset?->mac_address ?? ($draftRow['mac_address'] ?? null),
                    'warranty_start' => $asset?->warranty_start?->toDateString() ?? ($draftRow['warranty_start'] ?? null),
                    'warranty_end' => $asset?->warranty_end?->toDateString() ?? ($draftRow['warranty_end'] ?? null),
                    'asset_id' => $asset?->id,
                    'asset_code' => $asset?->asset_code,
                    'saved' => $asset !== null,
                ];
            }

            foreach ($bound->get($item->id, collect()) as $binding) {
                $asset = $binding->asset;
                if (! $asset) {
                    continue;
                }
                $rows[] = [
                    'row_key' => 'spare.'.$asset->id,
                    'customer_po_item_id' => $item->id,
                    'unit_index' => 0,
                    'category' => $item->category?->name,
                    'subcategory' => $item->subcategory?->name,
                    'product' => $this->productName($item),
                    'product_type_id' => $item->product_type_id,
                    'ownership' => $asset->ownership,
                    'usage_status' => $asset->usage_status,
                    'bound_spare' => true,
                    'bound_away' => false,
                    'bound_po_number' => null,
                    'origin_po_number' => $asset->customerPo?->displayNumber(),
                    'connected_po_number' => $po->displayNumber(),
                    'active_passive' => $asset->active_passive,
                    'active_passive_locked' => true,
                    'location_id' => $asset->location_id,
                    'serial_number' => $asset->serial_number,
                    'mac_address' => $asset->mac_address,
                    'warranty_start' => $asset->warranty_start?->toDateString(),
                    'warranty_end' => $asset->warranty_end?->toDateString(),
                    'asset_id' => $asset->id,
                    'asset_code' => $asset->asset_code,
                    'saved' => true,
                ];
            }
        }

        foreach ($this->extraProductIds($po, $saved) as $productId) {
            $product = ProductType::query()->with(['category', 'subcategory', 'manufacturer', 'equipmentModel'])->find($productId);
            if (! $product) {
                continue;
            }
            $units = $this->extraEntryUnits($po, $productId);
            for ($index = 1; $index <= $units; $index++) {
                $key = 'extra:'.$productId.':'.$index;
                $asset = $saved->get($key);
                $draftRow = $draftRows->get($key, []);
                $away = $asset?->spareBinding && (int) $asset->spareBinding->customer_po_id !== (int) $po->id;
                $rows[] = [
                    'row_key' => 'extra.'.$productId.'.'.$index,
                    'customer_po_item_id' => null,
                    'unit_index' => $index,
                    'category' => $product->category?->name,
                    'subcategory' => $product->subcategory?->name,
                    'product' => $this->productLabel($product),
                    'product_type_id' => $productId,
                    'ownership' => $asset?->ownership,
                    'usage_status' => $asset?->usage_status,
                    'bound_spare' => false,
                    'bound_away' => (bool) $away,
                    'bound_po_number' => $away ? $asset->spareBinding->customerPo?->displayNumber() : null,
                    'origin_po_number' => $asset?->customerPo?->displayNumber(),
                    'connected_po_number' => $away ? $asset->spareBinding->customerPo?->displayNumber() : null,
                    'active_passive' => $asset?->active_passive ?: ($draftRow['active_passive'] ?? 'active'),
                    'active_passive_locked' => $asset !== null,
                    'location_id' => $asset?->location_id ?? ($draftRow['location_id'] ?? null),
                    'serial_number' => $asset?->serial_number ?? ($draftRow['serial_number'] ?? null),
                    'mac_address' => $asset?->mac_address ?? ($draftRow['mac_address'] ?? null),
                    'warranty_start' => $asset?->warranty_start?->toDateString() ?? ($draftRow['warranty_start'] ?? null),
                    'warranty_end' => $asset?->warranty_end?->toDateString() ?? ($draftRow['warranty_end'] ?? null),
                    'asset_id' => $asset?->id,
                    'asset_code' => $asset?->asset_code,
                    'saved' => $asset !== null,
                ];
            }
        }

        return [
            'id' => $po->id,
            'po_number' => $po->po_number,
            'purchase_order_number' => $po->purchase_order_number,
            'project' => $po->project ? ['id' => $po->project->id, 'name' => $po->project->name] : null,
            'end_customer' => $po->endCustomer ? ['id' => $po->endCustomer->id, 'name' => $po->endCustomer->name] : null,
            'draft_saved_at' => $draft?->updated_at?->toDateTimeString(),
            'reconciliation' => $this->reconciliation->summary($po),
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function saveDraft(User $user, CustomerPo $po, array $rows): array
    {
        $original = $this->reconciliation->originalQuantities($po);
        $clean = $this->cleanRows($po, $rows);
        $draft = PoAssetDraft::query()->updateOrCreate(
            ['user_id' => $user->id, 'customer_po_id' => $po->id],
            ['payload' => ['rows' => $clean]],
        );

        $this->reconciliation->assertOriginalQuantities($po, $original);

        return [
            'draft_saved_at' => $draft->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function saveAssets(User $user, CustomerPo $po, array $rows): array
    {
        $original = $this->reconciliation->originalQuantities($po);
        $clean = $this->cleanRows($po, $rows);
        $statusId = AssetStatus::query()->where('slug', 'in_stock')->value('id');
        if (! $statusId) {
            throw ValidationException::withMessages([
                'rows' => 'In Stock status is missing.',
            ]);
        }

        $created = 0;
        $errors = [];
        $po->loadMissing('items');

        foreach ($clean as $row) {
            $existing = $this->existingAsset($po, $row);
            if ($existing) {
                continue;
            }

            $item = $row['customer_po_item_id']
                ? $po->items->firstWhere('id', $row['customer_po_item_id'])
                : null;
            $productId = $item?->product_type_id ?? ($row['product_type_id'] ?? null);
            if (! $productId || (! $item && ! $this->isExtraProduct($po, (int) $productId))) {
                continue;
            }
            $activePassive = $item?->active_passive ?: ($row['active_passive'] ?? ($item ? null : 'active'));
            if (! $this->rowStarted($row, $activePassive)) {
                continue;
            }
            $fieldErrors = $this->rowErrors($row, $activePassive);
            if ($fieldErrors !== []) {
                $errors = [...$errors, ...$fieldErrors];

                continue;
            }

            try {
                $assets = $this->assets->create([
                    'product_type_id' => $productId,
                    'active_passive' => $activePassive,
                    'project_id' => $po->project_id,
                    'location_id' => $row['location_id'],
                    'customer_id' => $po->end_customer_id,
                    'asset_status_id' => $statusId,
                    'serial_number' => $row['serial_number'],
                    'mac_address' => $row['mac_address'],
                    'warranty_start' => $row['warranty_start'],
                    'warranty_end' => $row['warranty_end'],
                    'quantity' => 1,
                ], $user);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $errors[$this->errorKey($row, (string) $field)] = $messages[0] ?? 'This unit could not be saved.';
                }

                continue;
            }

            $asset = $assets[0];
            $asset->forceFill([
                'customer_po_id' => $po->id,
                'customer_po_item_id' => $item?->id,
                'po_unit_index' => $row['unit_index'],
                'ownership' => 'customer',
                'usage_status' => 'installed',
            ])->save();
            $created++;
        }

        $remaining = array_values(array_filter($clean, function (array $row) use ($po): bool {
            return ! $this->existingAsset($po, $row);
        }));

        if ($remaining === []) {
            PoAssetDraft::query()
                ->where('user_id', $user->id)
                ->where('customer_po_id', $po->id)
                ->delete();
        } else {
            $this->saveDraft($user, $po, $remaining);
        }

        $this->reconciliation->assertOriginalQuantities($po, $original);

        return [
            'created' => $created,
            'errors' => $errors,
            'sheet' => $this->sheet($user, $po->fresh()),
        ];
    }

    public function unitCount(CustomerPoItem $item): int
    {
        $qty = (float) $item->qty;
        if ($qty <= 0) {
            return 0;
        }

        return (int) floor($qty + 0.00001);
    }

    public function entryUnits(CustomerPo $po, CustomerPoItem $item): int
    {
        $ordered = $this->unitCount($item);
        $received = $this->reconciliation->receivedUnits($po, $item);
        $savedMax = (int) Asset::query()
            ->where('customer_po_item_id', $item->id)
            ->max('po_unit_index');

        if ($this->reconciliation->usesReceipts($po)) {
            return max($received, $savedMax);
        }

        $bound = PoSpareBinding::query()->where('customer_po_item_id', $item->id)->count();
        if ($bound > 0) {
            return max($ordered - $bound, $savedMax, 0);
        }

        return max($ordered, $received, $savedMax);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function cleanRows(CustomerPo $po, array $rows): array
    {
        $po->loadMissing('items');
        $allowed = [];
        foreach ($po->items as $item) {
            $units = $this->entryUnits($po, $item);
            for ($index = 1; $index <= $units; $index++) {
                $allowed[$item->id.':'.$index] = true;
            }
        }

        foreach ($this->extraProductIds($po) as $productId) {
            $units = $this->extraEntryUnits($po, $productId);
            for ($index = 1; $index <= $units; $index++) {
                $allowed['extra:'.$productId.':'.$index] = true;
            }
        }

        $clean = [];
        foreach ($rows as $row) {
            $itemId = (int) ($row['customer_po_item_id'] ?? 0);
            $productId = (int) ($row['product_type_id'] ?? 0);
            $unit = (int) ($row['unit_index'] ?? 0);
            $key = $itemId > 0 ? $itemId.':'.$unit : 'extra:'.$productId.':'.$unit;
            if (! isset($allowed[$key])) {
                continue;
            }
            $clean[] = [
                'customer_po_item_id' => $itemId > 0 ? $itemId : null,
                'product_type_id' => $itemId > 0 ? null : $productId,
                'unit_index' => $unit,
                'active_passive' => in_array($row['active_passive'] ?? null, ['active', 'passive'], true) ? $row['active_passive'] : ($itemId > 0 ? null : 'active'),
                'location_id' => isset($row['location_id']) && $row['location_id'] !== '' && $row['location_id'] !== null ? (int) $row['location_id'] : null,
                'serial_number' => $this->nullable($row['serial_number'] ?? null),
                'mac_address' => $this->nullable($row['mac_address'] ?? null),
                'warranty_start' => $this->nullable($row['warranty_start'] ?? null),
                'warranty_end' => $this->nullable($row['warranty_end'] ?? null),
            ];
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowStarted(array $row, mixed $activePassive): bool
    {
        if ($row['serial_number'] !== null || $row['mac_address'] !== null || $row['warranty_start'] !== null || $row['warranty_end'] !== null) {
            return true;
        }

        return $activePassive === 'passive' && $row['location_id'] !== null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function rowErrors(array $row, mixed $activePassive): array
    {
        $errors = [];
        $prefix = $this->errorKey($row, '');
        if ($activePassive !== 'active' && $activePassive !== 'passive') {
            $errors[$prefix.'active_passive'] = 'Select Active or Passive.';
        }
        if ($row['location_id'] === null) {
            $errors[$prefix.'location_id'] = 'Select a location.';
        }
        $active = $activePassive === 'active';
        if ($active && $row['serial_number'] === null) {
            $errors[$prefix.'serial_number'] = 'Enter the serial number for this unit.';
        }
        if ($row['mac_address'] !== null && ! preg_match('/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$|^([0-9A-Fa-f]{4}\.){2}[0-9A-Fa-f]{4}$|^[0-9A-Fa-f]{12}$/', $row['mac_address'])) {
            $errors[$prefix.'mac_address'] = 'Enter a MAC address like AA:BB:CC:DD:EE:FF.';
        }
        if ($row['warranty_start'] && $row['warranty_end'] && $row['warranty_end'] < $row['warranty_start']) {
            $errors[$prefix.'warranty_end'] = 'Warranty end cannot be before the start date.';
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function errorKey(array $row, string $field): string
    {
        $prefix = $row['customer_po_item_id']
            ? $row['customer_po_item_id'].'.'.$row['unit_index']
            : 'extra.'.$row['product_type_id'].'.'.$row['unit_index'];
        $key = 'rows.'.$prefix;

        return $field === '' ? $key.'.' : $key.'.'.$field;
    }

    private function productName(CustomerPoItem $item): string
    {
        return $this->productLabel($item->productType);
    }

    private function productLabel(?ProductType $product): string
    {
        if (! $product) {
            return '—';
        }

        $parts = array_filter([
            $product->manufacturer?->name,
            $product->name,
            $product->equipmentModel?->name !== $product->name ? $product->equipmentModel?->name : null,
        ]);

        return $parts !== [] ? implode(' · ', $parts) : $product->name;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function draftKey(array $row): string
    {
        $itemId = (int) ($row['customer_po_item_id'] ?? 0);
        if ($itemId > 0) {
            return $itemId.':'.($row['unit_index'] ?? '');
        }

        return 'extra:'.((int) ($row['product_type_id'] ?? 0)).':'.($row['unit_index'] ?? '');
    }

    private function savedKey(Asset $asset): string
    {
        if ($asset->customer_po_item_id) {
            return $asset->customer_po_item_id.':'.$asset->po_unit_index;
        }

        return 'extra:'.$asset->product_type_id.':'.$asset->po_unit_index;
    }

    /**
     * @param  \Illuminate\Support\Collection<string, Asset>|null  $saved
     * @return list<int>
     */
    private function extraProductIds(CustomerPo $po, $saved = null): array
    {
        $fromReceipts = PoReceiptEntry::query()
            ->where('customer_po_id', $po->id)
            ->whereNull('customer_po_item_id')
            ->pluck('product_type_id');
        $fromSaved = Asset::query()
            ->where('customer_po_id', $po->id)
            ->whereNull('customer_po_item_id')
            ->pluck('product_type_id');

        return $fromReceipts
            ->merge($fromSaved)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function extraEntryUnits(CustomerPo $po, int $productId): int
    {
        $received = (float) PoReceiptEntry::query()
            ->where('customer_po_id', $po->id)
            ->whereNull('customer_po_item_id')
            ->where('product_type_id', $productId)
            ->sum('received_qty');
        $savedMax = (int) Asset::query()
            ->where('customer_po_id', $po->id)
            ->whereNull('customer_po_item_id')
            ->where('product_type_id', $productId)
            ->max('po_unit_index');

        return max((int) floor($received + 0.00001), $savedMax);
    }

    private function isExtraProduct(CustomerPo $po, int $productId): bool
    {
        return in_array($productId, $this->extraProductIds($po), true);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function existingAsset(CustomerPo $po, array $row): bool
    {
        $query = Asset::query()
            ->where('customer_po_id', $po->id)
            ->where('po_unit_index', $row['unit_index']);

        if (! empty($row['customer_po_item_id'])) {
            return $query->where('customer_po_item_id', $row['customer_po_item_id'])->exists();
        }

        return $query
            ->whereNull('customer_po_item_id')
            ->where('product_type_id', $row['product_type_id'] ?? 0)
            ->exists();
    }

    private function nullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
