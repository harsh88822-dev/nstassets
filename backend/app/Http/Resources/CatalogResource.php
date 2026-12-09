<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource->catalogArray();

        if (array_key_exists('equipmentModel', $data)) {
            $data['model'] = $data['equipmentModel'];
            unset($data['equipmentModel']);
        }

        return $data;
    }
}
