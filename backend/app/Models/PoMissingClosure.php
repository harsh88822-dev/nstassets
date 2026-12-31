<?php

namespace App\Models;

use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PoMissingClosure extends Model
{
    use SoftDeletes, TracksActor;

    protected $fillable = [
        'customer_po_id',
        'customer_po_item_id',
        'closed_qty',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'closed_qty' => 'decimal:2',
        ];
    }

    public function customerPoItem(): BelongsTo
    {
        return $this->belongsTo(CustomerPoItem::class);
    }
}
