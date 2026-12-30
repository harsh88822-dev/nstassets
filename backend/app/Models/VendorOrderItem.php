<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorOrderItem extends Model
{
    protected $fillable = [
        'vendor_order_id',
        'customer_po_item_id',
        'ordered_qty',
        'received_qty',
    ];

    protected function casts(): array
    {
        return [
            'ordered_qty' => 'decimal:2',
            'received_qty' => 'decimal:2',
        ];
    }

    public function vendorOrder(): BelongsTo
    {
        return $this->belongsTo(VendorOrder::class);
    }

    public function customerPoItem(): BelongsTo
    {
        return $this->belongsTo(CustomerPoItem::class);
    }
}
