<?php

namespace App\Http\Resources;

use App\Models\CustomerPo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CustomerPo */
class CustomerPoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'po_number' => $this->po_number,
            'purchase_order_number' => $this->purchase_order_number,
            'purchase_order_date' => $this->purchase_order_date?->toDateString(),
            'tender_no' => $this->tender_no,
            'tender_description' => $this->tender_description,
            'customer_id' => $this->customer_id,
            'customer_contact_person' => $this->customer_contact_person,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'end_customer_id' => $this->end_customer_id,
            'end_customer_contact_person' => $this->end_customer_contact_person,
            'end_customer_email' => $this->end_customer_email,
            'end_customer_phone' => $this->end_customer_phone,
            'project_id' => $this->project_id,
            'total_price' => $this->total_price,
            'customer' => $this->label($this->customer),
            'end_customer' => $this->label($this->endCustomer),
            'project' => $this->label($this->project),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'category_id' => $item->category_id,
                'subcategory_id' => $item->subcategory_id,
                'product_type_id' => $item->product_type_id,
                'active_passive' => $item->active_passive,
                'description' => $item->description,
                'qty' => $item->qty,
                'unit_price' => $item->unit_price,
                'total_price' => $item->total_price,
                'category' => $this->label($item->category),
                'subcategory' => $this->label($item->subcategory),
                'product' => $this->productLabel($item->productType),
                'product_type' => $item->productType?->name,
            ])->values()),
            'item_count' => $this->items_count ?? ($this->relationLoaded('items') ? $this->items->count() : null),
            'creator' => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null,
            'updater' => $this->updater ? ['id' => $this->updater->id, 'name' => $this->updater->name] : null,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function productLabel(mixed $product): ?array
    {
        if (! $product) {
            return null;
        }

        $model = $product->equipmentModel?->name;
        $code = $model ?: $product->name;
        $parts = array_values(array_filter([
            $code,
            $product->manufacturer?->name,
            $product->name && $product->name !== $code ? $product->name : null,
        ]));

        return [
            'id' => $product->id,
            'name' => $parts !== [] ? implode(' · ', $parts) : $product->name,
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function label(mixed $related): ?array
    {
        if (! $related) {
            return null;
        }

        return [
            'id' => $related->id,
            'name' => $related->name,
        ];
    }
}
