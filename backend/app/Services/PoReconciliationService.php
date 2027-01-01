<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\PoMissingClosure;
use App\Models\PoReceiptEntry;
use App\Models\PoSpareBinding;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PoReconciliationService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(CustomerPo $po): array
    {
        $po->loadMissing([
            'items.category',
            'items.subcategory',
            'items.productType.manufacturer',
            'items.productType.equipmentModel',
            'project',
            'customer',
            'endCustomer',
        ]);
        $this->consolidateReceipts($po);

        $receipts = PoReceiptEntry::query()
            ->where('customer_po_id', $po->id)
            ->with(['productType.manufacturer', 'productType.equipmentModel', 'category', 'subcategory'])
            ->orderBy('id')
            ->get();
        $closures = PoMissingClosure::query()
            ->where('customer_po_id', $po->id)
            ->get()
            ->keyBy('customer_po_item_id');
        $assetCounts = Asset::query()
            ->where('customer_po_id', $po->id)
            ->selectRaw('customer_po_item_id, count(*) as total')
            ->groupBy('customer_po_item_id')
            ->pluck('total', 'customer_po_item_id');
        $boundCounts = PoSpareBinding::query()
            ->where('customer_po_id', $po->id)
            ->selectRaw('customer_po_item_id, count(*) as total')
            ->groupBy('customer_po_item_id')
            ->pluck('total', 'customer_po_item_id');
        $usageCounts = $this->usageCounts($po);

        $usesReceipts = $receipts->isNotEmpty();
        $lines = [];

        foreach ($po->items as $item) {
            $itemReceipts = $receipts->where('customer_po_item_id', $item->id)->values();
            $received = $itemReceipts->isNotEmpty()
                ? $this->qty($itemReceipts->sum(fn (PoReceiptEntry $entry) => (float) $entry->received_qty))
                : $this->qty((float) ($assetCounts[$item->id] ?? 0));
            $usage = $usageCounts['item:'.$item->id] ?? ['spare' => 0, 'installed' => 0];
            $lines[] = $this->line(
                $item,
                $received,
                $closures->get($item->id),
                $itemReceipts,
                (int) ($assetCounts[$item->id] ?? 0),
                (int) ($boundCounts[$item->id] ?? 0),
                (int) $usage['spare'],
                (int) $usage['installed'],
            );
        }

        foreach ($receipts->whereNull('customer_po_item_id')->groupBy('product_type_id') as $productId => $extraReceipts) {
            $first = $extraReceipts->first();
            $received = $this->qty($extraReceipts->sum(fn (PoReceiptEntry $entry) => (float) $entry->received_qty));
            $savedAssets = Asset::query()
                ->where('customer_po_id', $po->id)
                ->whereNull('customer_po_item_id')
                ->where('product_type_id', $productId)
                ->count();
            $usage = $usageCounts['extra:'.$productId] ?? ['spare' => 0, 'installed' => 0];
            $customerQty = $this->qty((float) $usage['installed']);
            $nstQty = $this->qty((float) $usage['spare']);
            $extraLine = [
                'customer_po_item_id' => null,
                'extra' => true,
                'item_name' => $first?->productType?->name ?? 'Additional item',
                'category' => $first?->category?->name,
                'subcategory' => $first?->subcategory?->name,
                'make' => $first?->productType?->manufacturer?->name,
                'model' => $first?->productType?->equipmentModel?->name,
                'product_type_id' => (int) $productId,
                'po_qty' => 0.0,
                'received_qty' => $received,
                'missing_qty' => 0.0,
                'closed_missing_qty' => 0.0,
                'open_missing_qty' => 0.0,
                'additional_qty' => $received,
                'customer_qty' => $customerQty,
                'nst_qty' => $nstQty,
                'saved_assets' => $savedAssets,
                'bound_spare_qty' => 0.0,
                'remarks' => $extraReceipts->pluck('remarks')->filter()->implode(' · '),
                'ownership' => 'customer',
                'receipts' => $extraReceipts->map(fn (PoReceiptEntry $entry) => $this->receiptRow($entry))->values()->all(),
            ];
            $extraLine['ownership'] = $this->ownershipLabel($extraLine);
            $lines[] = $extraLine;
        }

        $poQty = $this->qty(collect($lines)->sum('po_qty'));
        $receivedQty = $this->qty(collect($lines)->sum('received_qty'));
        $boundSpareQty = $this->qty(collect($lines)->sum('bound_spare_qty'));
        $missingQty = $this->qty(collect($lines)->sum('open_missing_qty'));
        $additionalQty = $this->qty(collect($lines)->sum('additional_qty'));
        $customerOwned = $this->qty(collect($lines)->sum('customer_qty'));
        $nstOwned = $this->qty(collect($lines)->sum('nst_qty'));

        return [
            'id' => $po->id,
            'po_number' => $po->purchase_order_number ?: $po->po_number,
            'internal_po_number' => $po->po_number,
            'project' => $po->project ? ['id' => $po->project->id, 'name' => $po->project->name] : null,
            'customer' => $po->customer ? ['id' => $po->customer->id, 'name' => $po->customer->name] : null,
            'end_customer' => $po->endCustomer ? ['id' => $po->endCustomer->id, 'name' => $po->endCustomer->name] : null,
            'status' => $this->status($po, $poQty, $this->qty($receivedQty + $boundSpareQty)),
            'confirmed_at' => $po->reconciliation_confirmed_at?->toDateTimeString(),
            'uses_receipts' => $usesReceipts,
            'summary' => [
                'po_qty' => $poQty,
                'received_qty' => $receivedQty,
                'bound_spare_qty' => $boundSpareQty,
                'missing_qty' => $missingQty,
                'additional_qty' => $additionalQty,
                'customer_owned' => $customerOwned,
                'nst_owned' => $nstOwned,
            ],
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function dashboard(User $user, array $filters = []): array
    {
        $rows = $this->reportRows($user, $filters);
        $poIds = collect($rows)->pluck('customer_po_id')->unique();

        return [
            'po_qty' => $this->qty(collect($rows)->sum('po_qty')),
            'received_qty' => $this->qty(collect($rows)->sum('received_qty')),
            'bound_spare_qty' => $this->qty(collect($rows)->sum('bound_spare_qty')),
            'missing_qty' => $this->qty(collect($rows)->sum('open_missing_qty')),
            'additional_qty' => $this->qty(collect($rows)->sum('additional_qty')),
            'customer_owned' => $this->qty(collect($rows)->sum('customer_qty')),
            'nst_owned' => $this->qty(collect($rows)->sum('nst_qty')),
            'purchase_orders' => $poIds->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function reportRows(User $user, array $filters = []): array
    {
        $query = CustomerPo::query()->visibleTo($user)->with(['items', 'project', 'customer', 'endCustomer']);

        if (! empty($filters['project_id'])) {
            $query->where('project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['customer_po_id'])) {
            $query->where('id', (int) $filters['customer_po_id']);
        }
        if (! empty($filters['party_id'])) {
            $query->where('customer_id', (int) $filters['party_id']);
        }
        if (! empty($filters['customer_id'])) {
            $query->where('end_customer_id', (int) $filters['customer_id']);
        }

        $rows = [];
        foreach ($query->orderByDesc('id')->get() as $po) {
            $summary = $this->summary($po);
            if (! empty($filters['reconciliation_status']) && $summary['status'] !== $filters['reconciliation_status']) {
                continue;
            }
            foreach ($summary['lines'] as $line) {
                if (! empty($filters['ownership'])) {
                    $ownership = $filters['ownership'];
                    if ($ownership === 'customer' && $line['customer_qty'] <= 0) {
                        continue;
                    }
                    if ($ownership === 'nst' && $line['nst_qty'] <= 0) {
                        continue;
                    }
                    if ($ownership === 'missing' && $line['open_missing_qty'] <= 0) {
                        continue;
                    }
                }
                $rows[] = [
                    'customer_po_id' => $po->id,
                    'project' => $summary['project']['name'] ?? '—',
                    'po_number' => $summary['po_number'],
                    'customer' => $summary['customer']['name'] ?? '—',
                    'end_customer' => $summary['end_customer']['name'] ?? '—',
                    'item_name' => $line['item_name'],
                    'category' => $line['category'] ?? '—',
                    'subcategory' => $line['subcategory'] ?? '—',
                    'make' => $line['make'] ?? '—',
                    'model' => $line['model'] ?? '—',
                    'po_qty' => $line['po_qty'],
                    'received_qty' => $line['received_qty'],
                    'bound_spare_qty' => $line['bound_spare_qty'],
                    'missing_qty' => $line['open_missing_qty'],
                    'additional_qty' => $line['additional_qty'],
                    'customer_qty' => $line['customer_qty'],
                    'nst_qty' => $line['nst_qty'],
                    'ownership' => $this->ownershipLabel($line),
                    'status' => $this->statusLabel($summary['status']),
                    'remarks' => $line['remarks'] ?: '—',
                    'open_missing_qty' => $line['open_missing_qty'],
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function addReceipt(CustomerPo $po, array $data, User $user): array
    {
        return DB::transaction(function () use ($po, $data, $user): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->originalQuantities($locked);
            $item = $this->resolveItem($locked, $data);
            $product = $item?->productType ?? ProductType::query()->findOrFail((int) $data['product_type_id']);

            $qty = $this->receiptQty($data['received_qty'] ?? null);
            $existing = $this->lineReceipts($locked, $item?->id, $item ? null : $product->id);
            $this->assertReceiptTotal($locked, $item?->id, $qty, 0, $item ? null : $product->id);

            if ($existing->isNotEmpty()) {
                $entry = $existing->first();
                $entry->fill([
                    'received_qty' => $qty,
                    'remarks' => array_key_exists('remarks', $data) ? $this->text($data['remarks']) : $entry->remarks,
                    'updated_by' => $user->id,
                ])->save();
                $this->deleteReceipts($existing->slice(1));
            } else {
                PoReceiptEntry::query()->create([
                    'customer_po_id' => $locked->id,
                    'customer_po_item_id' => $item?->id,
                    'product_type_id' => $product->id,
                    'category_id' => $item?->category_id ?? $product->category_id,
                    'subcategory_id' => $item?->subcategory_id ?? $product->subcategory_id,
                    'received_qty' => $qty,
                    'remarks' => $this->text($data['remarks'] ?? null),
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
            }

            $this->reopen($locked);
            $this->clampClosure($locked, $item);
            $this->assertOriginalQuantities($locked, $original);

            return $this->summary($locked->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateReceipt(CustomerPo $po, PoReceiptEntry $entry, array $data, User $user): array
    {
        return DB::transaction(function () use ($po, $entry, $data, $user): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->originalQuantities($locked);
            $entry = PoReceiptEntry::query()->where('customer_po_id', $locked->id)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $nextQty = $this->receiptQty($data['received_qty'] ?? $entry->received_qty);
            $this->assertReceiptTotal($locked, $entry->customer_po_item_id, $nextQty, 0, $entry->customer_po_item_id ? null : $entry->product_type_id);

            $entry->fill([
                'received_qty' => $nextQty,
                'remarks' => array_key_exists('remarks', $data) ? $this->text($data['remarks']) : $entry->remarks,
                'updated_by' => $user->id,
            ])->save();
            $this->deleteReceipts($this->lineReceipts($locked, $entry->customer_po_item_id, $entry->customer_po_item_id ? null : $entry->product_type_id)->where('id', '!=', $entry->id));

            $this->reopen($locked);
            $this->clampClosure($locked, $entry->customerPoItem);
            $this->assertOriginalQuantities($locked, $original);

            return $this->summary($locked->fresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteReceipt(CustomerPo $po, PoReceiptEntry $entry): array
    {
        return DB::transaction(function () use ($po, $entry): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->originalQuantities($locked);
            $entry = PoReceiptEntry::query()->where('customer_po_id', $locked->id)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $this->assertReceiptTotal($locked, $entry->customer_po_item_id, 0, 0, $entry->customer_po_item_id ? null : $entry->product_type_id);
            $item = $entry->customerPoItem;
            $this->deleteReceipts($this->lineReceipts($locked, $entry->customer_po_item_id, $entry->customer_po_item_id ? null : $entry->product_type_id));
            $this->reopen($locked);
            $this->clampClosure($locked, $item);
            $this->assertOriginalQuantities($locked, $original);

            return $this->summary($locked->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function closeMissing(CustomerPo $po, array $data, User $user): array
    {
        return DB::transaction(function () use ($po, $data, $user): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->originalQuantities($locked);
            $item = $locked->items()->whereKey((int) $data['customer_po_item_id'])->firstOrFail();
            $summary = $this->summary($locked);
            $line = collect($summary['lines'])->firstWhere('customer_po_item_id', $item->id);
            $open = (float) ($line['open_missing_qty'] ?? 0);
            $closed = $this->positiveQty($data['closed_qty'] ?? $open);
            if ($closed - $open > 0.00001) {
                throw ValidationException::withMessages([
                    'closed_qty' => 'Closed quantity cannot be more than the missing quantity.',
                ]);
            }

            $closure = PoMissingClosure::withTrashed()->where('customer_po_item_id', $item->id)->first();
            if ($closure) {
                $closure->restore();
                $closure->fill([
                    'closed_qty' => $closed,
                    'remarks' => $this->text($data['remarks'] ?? null),
                    'updated_by' => $user->id,
                ])->save();
            } else {
                PoMissingClosure::query()->create([
                    'customer_po_id' => $locked->id,
                    'customer_po_item_id' => $item->id,
                    'closed_qty' => $closed,
                    'remarks' => $this->text($data['remarks'] ?? null),
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
            }
            $this->reopen($locked);
            $this->assertOriginalQuantities($locked, $original);

            return $this->summary($locked->fresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function confirm(CustomerPo $po, User $user): array
    {
        return DB::transaction(function () use ($po, $user): array {
            $locked = CustomerPo::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $original = $this->originalQuantities($locked);
            $summary = $this->summary($locked);
            if ((float) $summary['summary']['missing_qty'] > 0) {
                throw ValidationException::withMessages([
                    'reconciliation' => 'Close or receive the missing quantity before confirming reconciliation.',
                ]);
            }

            $locked->forceFill([
                'reconciliation_confirmed_at' => now(),
                'reconciliation_confirmed_by' => $user->id,
            ])->save();
            $this->assertOriginalQuantities($locked, $original);

            return $this->summary($locked->fresh());
        });
    }

    /**
     * @return array<int, float>
     */
    public function originalQuantities(CustomerPo $po): array
    {
        return $po->items()
            ->pluck('qty', 'id')
            ->map(fn ($qty) => $this->qty((float) $qty))
            ->all();
    }

    /**
     * @param  array<int, float>  $before
     */
    public function assertOriginalQuantities(CustomerPo $po, array $before): void
    {
        if ($this->originalQuantities($po->fresh() ?? $po) != $before) {
            throw ValidationException::withMessages([
                'qty' => 'The submitted PO quantity cannot be changed by asset or receipt entry.',
            ]);
        }
    }

    public function receivedUnits(CustomerPo $po, CustomerPoItem $item): int
    {
        $summary = $this->summary($po);
        $line = collect($summary['lines'])->firstWhere('customer_po_item_id', $item->id);
        $received = (float) ($line['received_qty'] ?? 0);

        return (int) floor($received + 0.00001);
    }

    public function usesReceipts(CustomerPo $po): bool
    {
        return PoReceiptEntry::query()->where('customer_po_id', $po->id)->exists();
    }

    public function afterQuantityChange(CustomerPo $po): void
    {
        $po = $po->fresh(['items']) ?? $po;
        $this->reopen($po);
        foreach ($po->items as $item) {
            $this->clampClosure($po, $item);
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PoReceiptEntry>  $receipts
     * @return array<string, mixed>
     */
    private function line(CustomerPoItem $item, float $received, ?PoMissingClosure $closure, $receipts, int $savedAssets, int $boundSpares = 0, int $spareAssets = 0, int $installedAssets = 0): array
    {
        $poQty = $this->qty((float) $item->qty);
        $bound = $this->qty((float) $boundSpares);
        $covered = $this->qty($received + $bound);
        $additional = $this->qty(max($received - $poQty, 0));
        $customerQty = $this->qty((float) $installedAssets);
        $nstQty = $this->qty($spareAssets + $bound);
        $missing = $this->qty(max($poQty - $covered, 0));
        $closed = $this->qty(min((float) ($closure?->closed_qty ?? 0), $missing));
        $openMissing = $this->qty(max($missing - $closed, 0));
        $product = $item->productType;

        return [
            'customer_po_item_id' => $item->id,
            'extra' => false,
            'item_name' => $product?->name ?? 'Item',
            'category' => $item->category?->name,
            'subcategory' => $item->subcategory?->name,
            'make' => $product?->manufacturer?->name,
            'model' => $product?->equipmentModel?->name,
            'product_type_id' => $item->product_type_id,
            'po_qty' => $poQty,
            'received_qty' => $received,
            'bound_spare_qty' => $bound,
            'missing_qty' => $missing,
            'closed_missing_qty' => $closed,
            'open_missing_qty' => $openMissing,
            'additional_qty' => $additional,
            'customer_qty' => $customerQty,
            'nst_qty' => $nstQty,
            'saved_assets' => $savedAssets,
            'remarks' => collect([$receipts->pluck('remarks')->filter()->implode(' · '), $closure?->remarks])->filter()->implode(' · '),
            'ownership' => $nstQty > 0 && $customerQty > 0 ? 'mixed' : ($nstQty > 0 ? 'nst' : ($openMissing > 0 ? 'missing' : 'customer')),
            'receipts' => $receipts->map(fn (PoReceiptEntry $entry) => $this->receiptRow($entry))->values()->all(),
        ];
    }

    /**
     * @return array<int, int>
     */
    /**
     * @return array<string, array{spare: int, installed: int}>
     */
    private function usageCounts(CustomerPo $po): array
    {
        $counts = [];

        Asset::query()
            ->where('customer_po_id', $po->id)
            ->whereDoesntHave('spareBinding', fn ($query) => $query->where('customer_po_id', '!=', $po->id))
            ->get(['customer_po_item_id', 'product_type_id', 'usage_status'])
            ->each(function (Asset $asset) use (&$counts): void {
                $key = $asset->customer_po_item_id
                    ? 'item:'.$asset->customer_po_item_id
                    : 'extra:'.$asset->product_type_id;
                $counts[$key] ??= ['spare' => 0, 'installed' => 0];
                if ($asset->usage_status === 'spare') {
                    $counts[$key]['spare']++;
                } else {
                    $counts[$key]['installed']++;
                }
            });

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    private function receiptRow(PoReceiptEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'customer_po_item_id' => $entry->customer_po_item_id,
            'received_qty' => $this->qty((float) $entry->received_qty),
            'remarks' => $entry->remarks,
        ];
    }

    private function status(CustomerPo $po, float $poQty, float $received): string
    {
        if ($po->reconciliation_confirmed_at) {
            return 'reconciled';
        }
        if ($received <= 0) {
            return 'pending';
        }
        if ($received + 0.00001 < $poQty) {
            return 'partially_received';
        }
        if (abs($received - $poQty) < 0.00001) {
            return 'fully_received';
        }

        return 'over_received';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveItem(CustomerPo $po, array $data): ?CustomerPoItem
    {
        if (! empty($data['customer_po_item_id'])) {
            return $po->items()->whereKey((int) $data['customer_po_item_id'])->firstOrFail();
        }
        if (empty($data['product_type_id'])) {
            throw ValidationException::withMessages([
                'customer_po_item_id' => 'Select a part code or an additional part code.',
            ]);
        }

        return null;
    }

    private function assertReceiptTotal(CustomerPo $po, ?int $itemId, float $replacementQty, int $exceptId, ?int $productTypeId = null): void
    {
        if ($itemId) {
            $other = (float) PoReceiptEntry::query()
                ->where('customer_po_id', $po->id)
                ->where('customer_po_item_id', $itemId)
                ->when($exceptId > 0, fn ($query) => $query->where('id', '!=', $exceptId))
                ->sum('received_qty');
            $saved = Asset::query()->where('customer_po_item_id', $itemId)->count();
        } elseif ($productTypeId) {
            $other = (float) PoReceiptEntry::query()
                ->where('customer_po_id', $po->id)
                ->whereNull('customer_po_item_id')
                ->where('product_type_id', $productTypeId)
                ->when($exceptId > 0, fn ($query) => $query->where('id', '!=', $exceptId))
                ->sum('received_qty');
            $saved = Asset::query()
                ->where('customer_po_id', $po->id)
                ->whereNull('customer_po_item_id')
                ->where('product_type_id', $productTypeId)
                ->count();
        } else {
            return;
        }

        $next = $exceptId > 0 ? $other + $replacementQty : $replacementQty;
        if ($next + 0.00001 < $saved) {
            throw ValidationException::withMessages([
                'received_qty' => 'Received quantity cannot be less than the assets already saved for this item.',
            ]);
        }
    }

    private function clampClosure(CustomerPo $po, ?CustomerPoItem $item): void
    {
        if (! $item) {
            return;
        }

        $closure = PoMissingClosure::query()->where('customer_po_item_id', $item->id)->first();
        if (! $closure) {
            return;
        }

        $summary = $this->summary($po->fresh());
        $line = collect($summary['lines'])->firstWhere('customer_po_item_id', $item->id);
        $missing = (float) ($line['missing_qty'] ?? 0);
        if ($missing <= 0) {
            $closure->delete();

            return;
        }
        if ((float) $closure->closed_qty > $missing) {
            $closure->closed_qty = $missing;
            $closure->save();
        }
    }

    private function reopen(CustomerPo $po): void
    {
        if (! $po->reconciliation_confirmed_at) {
            return;
        }

        $po->forceFill([
            'reconciliation_confirmed_at' => null,
            'reconciliation_confirmed_by' => null,
        ])->save();
    }

    private function consolidateReceipts(CustomerPo $po): void
    {
        $groups = PoReceiptEntry::query()
            ->where('customer_po_id', $po->id)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PoReceiptEntry $entry) => $entry->customer_po_item_id
                ? 'item:'.$entry->customer_po_item_id
                : 'extra:'.$entry->product_type_id);

        foreach ($groups as $rows) {
            if ($rows->count() < 2) {
                continue;
            }

            $keep = $rows->first();
            $remarks = $rows->pluck('remarks')->filter()->unique()->implode(' · ');
            $keep->fill([
                'received_qty' => $this->qty((float) $rows->sum(fn (PoReceiptEntry $entry) => (float) $entry->received_qty)),
                'remarks' => $remarks !== '' ? $remarks : $keep->remarks,
            ])->save();
            $this->deleteReceipts($rows->slice(1));
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, PoReceiptEntry>
     */
    private function lineReceipts(CustomerPo $po, ?int $itemId, ?int $productTypeId)
    {
        return PoReceiptEntry::query()
            ->where('customer_po_id', $po->id)
            ->when($itemId, fn ($query) => $query->where('customer_po_item_id', $itemId))
            ->when(! $itemId, fn ($query) => $query->whereNull('customer_po_item_id')->where('product_type_id', $productTypeId))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PoReceiptEntry>  $entries
     */
    private function deleteReceipts($entries): void
    {
        foreach ($entries as $entry) {
            $entry->delete();
        }
    }

    private function receiptQty(mixed $value): float
    {
        if (! is_numeric($value) || (float) $value < 0) {
            throw ValidationException::withMessages([
                'received_qty' => 'Enter a quantity of zero or more.',
            ]);
        }

        return $this->qty((float) $value);
    }

    private function positiveQty(mixed $value): float
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            throw ValidationException::withMessages([
                'received_qty' => 'Enter a quantity greater than zero.',
            ]);
        }

        return $this->qty((float) $value);
    }

    private function qty(float $value): float
    {
        return round($value, 2);
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function ownershipLabel(array $line): string
    {
        if ((float) $line['nst_qty'] > 0 && (float) $line['customer_qty'] > 0) {
            return 'Customer and NST';
        }
        if ((float) $line['nst_qty'] > 0) {
            return 'NST Property';
        }
        if ((float) $line['open_missing_qty'] > 0 && (float) $line['received_qty'] <= 0) {
            return 'Missing / Pending';
        }
        if ((float) $line['customer_qty'] <= 0 && (float) $line['received_qty'] > 0) {
            return 'Pending serials';
        }

        return 'Customer Property';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pending',
            'partially_received' => 'Partially Received',
            'fully_received' => 'Fully Received',
            'over_received' => 'Over Received',
            'reconciled' => 'Reconciled',
            default => $status,
        };
    }
}
