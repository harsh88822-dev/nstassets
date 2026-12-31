<?php

namespace App\Http\Resources;

use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Asset */
class AssetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'asset_code' => $this->asset_code,
            'qr_reference' => $this->qr_reference,
            'product_type_id' => $this->product_type_id,
            'active_passive' => $this->active_passive,
            'product_number' => $this->productType?->product_number,
            'product_name' => $this->productType?->name,
            'project_id' => $this->project_id,
            'location_id' => $this->location_id,
            'customer_id' => $this->customer_id,
            'ownership' => $this->ownership,
            'usage_status' => $this->usage_status,
            'ordered_po' => $this->poLabel($this->customerPo),
            'connected_po' => $this->poLabel($this->spareBinding?->customerPo),
            'contract_id' => $this->contract_id,
            'assigned_to' => $this->assigned_to,
            'asset_status_id' => $this->asset_status_id,
            'serial_number' => $this->serial_number,
            'serial_duplicate_override' => $this->serial_duplicate_override,
            'serial_override_reason' => $this->serial_override_reason,
            'rma_replaced' => (bool) $this->rma_replaced,
            'rma_count' => (int) $this->rma_count,
            'original_serial_number' => $this->original_serial_number,
            'rma_date' => $this->rma_date?->toDateString(),
            'warranty_start' => $this->warranty_start?->toDateString(),
            'warranty_end' => $this->warranty_end?->toDateString(),
            'warranty_status' => $this->warrantyStatus(),
            'purchase_date' => $this->purchase_date?->toDateString(),
            'installation_date' => $this->installation_date?->toDateString(),
            'description' => $this->description,
            'remarks' => $this->remarks,
            'ip_address' => $this->ip_address,
            'mac_address' => $this->mac_address,
            'hostname' => $this->hostname,
            'category' => $this->label($this->category),
            'subcategory' => $this->label($this->subcategory),
            'manufacturer' => $this->label($this->manufacturer),
            'model' => $this->label($this->equipmentModel),
            'project' => $this->label($this->project),
            'location' => $this->label($this->location),
            'customer' => $this->label($this->customer),
            'contract' => $this->contract ? [
                'id' => $this->contract->id,
                'name' => $this->contract->contract_number,
            ] : null,
            'status' => $this->assetStatus ? [
                'id' => $this->assetStatus->id,
                'name' => $this->assetStatus->name,
            ] : null,
            'assignee' => $this->assignedUser ? [
                'id' => $this->assignedUser->id,
                'name' => $this->assignedUser->name,
            ] : null,
            'creator' => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null,
            'updater' => $this->updater ? [
                'id' => $this->updater->id,
                'name' => $this->updater->name,
            ] : null,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }

    private function warrantyStatus(): string
    {
        if (! $this->warranty_end) {
            return 'none';
        }

        $end = $this->warranty_end->copy()->startOfDay();
        $today = now()->startOfDay();

        if ($end->lt($today)) {
            return 'expired';
        }

        if ($end->lte($today->copy()->addDays(90))) {
            return 'expiring';
        }

        return 'active';
    }

    private function label(mixed $related): ?array
    {
        if (! $related) {
            return null;
        }

        return [
            'id' => $related->id,
            'name' => $related instanceof \App\Models\Location ? $related->displayLabel() : $related->name,
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function poLabel(mixed $po): ?array
    {
        if (! $po) {
            return null;
        }

        return [
            'id' => $po->id,
            'name' => $po->displayNumber(),
        ];
    }
}
