<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerPoItem extends Model
{
    protected $fillable = [
        'customer_po_id',
        'category_id',
        'subcategory_id',
        'product_type_id',
        'active_passive',
        'description',
        'qty',
        'unit_price',
        'total_price',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'total_price' => 'decimal:2',
        ];
    }

    public function customerPo(): BelongsTo
    {
        return $this->belongsTo(CustomerPo::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function vendorOrderItems(): HasMany
    {
        return $this->hasMany(VendorOrderItem::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'customer_po_item_id');
    }
}
