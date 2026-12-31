<?php

namespace App\Http\Resources;

use App\Models\SaasSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SaasSubscription */
class SaasSubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subscription_id' => $this->subscription_id,
            'product_type_id' => $this->product_type_id,
            'project_id' => $this->project_id,
            'category_id' => $this->category_id,
            'location_id' => $this->location_id,
            'customer_id' => $this->customer_id,
            'contract_id' => $this->contract_id,
            'contract_number' => $this->contract_number ?? $this->contract?->contract_number,
            'license_start_date' => $this->license_start_date?->toDateString(),
            'license_end_date' => $this->license_end_date?->toDateString(),
            'purchase_date' => $this->purchase_date?->toDateString(),
            'installation_date' => $this->installation_date?->toDateString(),
            'product' => $this->label($this->productType),
            'project' => $this->label($this->project),
            'category' => $this->label($this->category),
            'location' => $this->label($this->location),
            'customer' => $this->label($this->customer),
            'creator' => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null,
            'updater' => $this->updater ? ['id' => $this->updater->id, 'name' => $this->updater->name] : null,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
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
            'name' => $related instanceof \App\Models\Location ? $related->displayLabel() : $related->name,
        ];
    }
}
