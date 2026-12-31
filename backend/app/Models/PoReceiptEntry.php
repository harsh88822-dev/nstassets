<?php

namespace App\Models;

use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PoReceiptEntry extends Model
{
    use SoftDeletes, TracksActor;

    protected $fillable = [
        'customer_po_id',
        'customer_po_item_id',
        'product_type_id',
        'category_id',
        'subcategory_id',
        'received_qty',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'received_qty' => 'decimal:2',
        ];
    }

    public function customerPo(): BelongsTo
    {
        return $this->belongsTo(CustomerPo::class);
    }

    public function customerPoItem(): BelongsTo
    {
        return $this->belongsTo(CustomerPoItem::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }
}
