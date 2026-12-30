<?php

namespace App\Http\Resources;

use App\Models\VendorOrder;
use App\Services\PoQuantityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VendorOrder */
class VendorOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $quantities = app(PoQuantityService::class);

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'customer_po_id' => $this->customer_po_id,
            'vendor_name' => $this->vendor_name,
            'vendor_order_number' => $this->vendor_order_number,
            'order_date' => $this->order_date?->toDateString(),
            'customer_po' => $this->customerPo ? [
                'id' => $this->customerPo->id,
                'name' => $this->customerPo->purchase_order_number ?: $this->customerPo->po_number,
                'po_number' => $this->customerPo->po_number,
            ] : null,
            'project' => $this->customerPo?->project ? [
                'id' => $this->customerPo->project->id,
                'name' => $this->customerPo->project->name,
            ] : null,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(function ($item) use ($quantities) {
                $poItem = $item->customerPoItem;

                return [
                    'id' => $item->id,
                    'customer_po_item_id' => $item->customer_po_item_id,
                    'ordered_qty' => $quantities->qty($item->ordered_qty),
                    'received_qty' => $quantities->qty($item->received_qty),
                    'customer_qty' => $poItem ? $quantities->qty($poItem->qty) : null,
                    'category' => $poItem?->category?->name,
                    'subcategory' => $poItem?->subcategory?->name,
                    'product' => $poItem ? $quantities->productName($poItem) : null,
                ];
            })->values()),
            'item_count' => $this->items_count ?? ($this->relationLoaded('items') ? $this->items->count() : null),
            'creator' => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null,
            'updater' => $this->updater ? ['id' => $this->updater->id, 'name' => $this->updater->name] : null,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
