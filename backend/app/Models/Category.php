<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = ['name', 'description', 'status'];

    public function subcategories(): HasMany
    {
        return $this->hasMany(Subcategory::class);
    }

    public function catalogFields(): array
    {
        return ['name', 'description', 'status'];
    }
}
