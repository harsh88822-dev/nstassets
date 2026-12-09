<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductType extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = [
        'product_number',
        'name',
        'category_id',
        'subcategory_id',
        'manufacturer_id',
        'model_id',
        'description',
        'status',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function equipmentModel(): BelongsTo
    {
        return $this->belongsTo(EquipmentModel::class, 'model_id');
    }

    public function catalogFields(): array
    {
        return [
            'product_number',
            'name',
            'category_id',
            'subcategory_id',
            'manufacturer_id',
            'model_id',
            'description',
            'status',
        ];
    }

    public function catalogRelations(): array
    {
        return ['category', 'subcategory', 'manufacturer', 'equipmentModel'];
    }
}
