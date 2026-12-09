<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;

class AssetStatus extends Model
{
    use PresentsCatalog, TracksActor;

    protected $fillable = ['name', 'slug', 'description', 'is_system', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function catalogFields(): array
    {
        return ['name', 'slug', 'description', 'is_system', 'sort_order', 'is_active'];
    }
}
