<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subcategory extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = ['category_id', 'name', 'description', 'status'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function productTypes(): HasMany
    {
        return $this->hasMany(ProductType::class);
    }

    public function catalogFields(): array
    {
        return ['category_id', 'name', 'description', 'status'];
    }

    public function catalogRelations(): array
    {
        return ['category'];
    }
}
