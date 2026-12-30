<?php

namespace App\Models;

use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorOrder extends Model
{
    use SoftDeletes, TracksActor;

    protected $fillable = [
        'order_number',
        'customer_po_id',
        'vendor_name',
        'vendor_order_number',
        'order_date',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
        ];
    }

    public function customerPo(): BelongsTo
    {
        return $this->belongsTo(CustomerPo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VendorOrderItem::class)->orderBy('id');
    }

    /**
     * @param  Builder<VendorOrder>  $query
     * @return Builder<VendorOrder>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('customerPo', fn (Builder $po) => $po->visibleTo($user));
    }
}
