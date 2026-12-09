<?php

namespace App\Http\Resources;

use App\Models\AssetRma;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssetRma */
class AssetRmaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'asset_id' => $this->asset_id,
            'asset_code' => $this->asset?->asset_code,
            'project' => $this->project ? [
                'id' => $this->project->id,
                'name' => $this->project->name,
            ] : null,
            'product_name' => $this->asset?->productType?->name,
            'product_number' => $this->asset?->productType?->product_number,
            'old_serial_number' => $this->old_serial_number,
            'new_serial_number' => $this->new_serial_number,
            'reason' => $this->reason,
            'rma_date' => $this->rma_date?->toDateString() ?? $this->created_at?->toDateString(),
            'performed_by' => $this->performer ? [
                'id' => $this->performer->id,
                'name' => $this->performer->name,
            ] : null,
            'created_at' => $this->created_at?->toDateTimeString(),
        ];
    }
}
