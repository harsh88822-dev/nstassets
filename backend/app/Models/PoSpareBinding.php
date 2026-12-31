<?php

namespace App\Models;

use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PoSpareBinding extends Model
{
    use TracksActor;

    protected $fillable = [
        'asset_id',
        'customer_po_id',
        'customer_po_item_id',
        'origin_project_id',
        'origin_customer_id',
        'origin_location_id',
        'created_by',
        'updated_by',
    ];

    public function originLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function customerPo(): BelongsTo
    {
        return $this->belongsTo(CustomerPo::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CustomerPoItem::class, 'customer_po_item_id');
    }
}
