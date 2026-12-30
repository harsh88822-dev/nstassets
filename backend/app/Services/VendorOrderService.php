<?php

namespace App\Services;

use App\Models\CustomerPo;
use App\Models\User;
use App\Models\VendorOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorOrderService
{
    public function __construct(
        private readonly IdentifierService $identifiers,
        private readonly PoQuantityService $quantities,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): VendorOrder
    {
        $po = $this->visiblePo($actor, (int) $data['customer_po_id']);

        return DB::transaction(function () use ($data, $actor, $po) {
            $record = VendorOrder::query()->create([
                'order_number' => $this->identifiers->nextVendorOrderNumber(),
                'customer_po_id' => $po->id,
                'vendor_name' => trim((string) $data['vendor_name']),
                'vendor_order_number' => $this->text($data['vendor_order_number'] ?? null),
                'order_date' => $data['order_date'],
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->syncItems($record, $po, $data['items']);

            return $record->fresh(['items']) ?? $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(VendorOrder $record, array $data, User $actor): VendorOrder
    {
        $po = $this->visiblePo($actor, (int) $record->customer_po_id);

        return DB::transaction(function () use ($record, $data, $actor, $po) {
            $record->fill([
                'vendor_name' => trim((string) $data['vendor_name']),
                'vendor_order_number' => $this->text($data['vendor_order_number'] ?? null),
                'order_date' => $data['order_date'],
                'updated_by' => $actor->id,
            ]);
            $record->save();
            $this->syncItems($record, $po, $data['items']);

            return $record->fresh(['items']) ?? $record;
        });
    }

    public function delete(VendorOrder $record): void
    {
        DB::transaction(function () use ($record) {
            $record->items()->delete();
            $record->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function customerPoLines(CustomerPo $po, ?int $exceptVendorOrderId = null): array
    {
        $po->load(['project', 'items.category', 'items.subcategory', 'items.productType.manufacturer', 'items.productType.equipmentModel']);
        $totals = $this->quantities->totalsByItem($exceptVendorOrderId);

        return [
            'id' => $po->id,
            'purchase_order_number' => $po->purchase_order_number,
            'po_number' => $po->po_number,
            'project' => $po->project ? ['id' => $po->project->id, 'name' => $po->project->name] : null,
            'lines' => $po->items->map(function ($item) use ($totals) {
                $already = $totals[$item->id] ?? ['ordered_qty' => 0.0, 'received_qty' => 0.0];

                return [
                    'customer_po_item_id' => $item->id,
                    'category' => $item->category?->name,
                    'subcategory' => $item->subcategory?->name,
                    'product' => $this->quantities->productName($item),
                    'customer_qty' => $this->quantities->qty($item->qty),
                    'already_ordered_qty' => $already['ordered_qty'],
                    'already_received_qty' => $already['received_qty'],
                ];
            })->values()->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItems(VendorOrder $record, CustomerPo $po, array $items): void
    {
        $poItemIds = $po->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $kept = [];
        $hasQuantity = false;

        foreach (array_values($items) as $index => $item) {
            $itemId = (int) ($item['customer_po_item_id'] ?? 0);
            if (! in_array($itemId, $poItemIds, true)) {
                throw ValidationException::withMessages([
                    "items.$index.customer_po_item_id" => 'Choose a product line from this customer PO.',
                ]);
            }

            $ordered = $this->quantities->qty($item['ordered_qty'] ?? 0);
            $received = $this->quantities->qty($item['received_qty'] ?? 0);
            if ($ordered < 0 || $received < 0) {
                throw ValidationException::withMessages([
                    "items.$index.ordered_qty" => 'Quantity cannot be negative.',
                ]);
            }
            if ($ordered == 0.0 && $received == 0.0) {
                continue;
            }

            $hasQuantity = true;
            $line = $record->items()->updateOrCreate(
                ['customer_po_item_id' => $itemId],
                ['ordered_qty' => $ordered, 'received_qty' => $received],
            );
            $kept[] = $line->id;
        }

        if (! $hasQuantity) {
            throw ValidationException::withMessages([
                'items' => 'Enter a vendor quantity or a received quantity for at least one product.',
            ]);
        }

        $record->items()->whereNotIn('id', $kept)->delete();
    }

    private function visiblePo(User $actor, int $customerPoId): CustomerPo
    {
        $po = CustomerPo::query()->visibleTo($actor)->find($customerPoId);
        if (! $po) {
            throw ValidationException::withMessages([
                'customer_po_id' => 'Choose a customer PO you can access.',
            ]);
        }

        return $po;
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }
}
