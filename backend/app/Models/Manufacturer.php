<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Manufacturer extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = ['name', 'description', 'website', 'status'];

    public function equipmentModels(): HasMany
    {
        return $this->hasMany(EquipmentModel::class);
    }

    public function catalogFields(): array
    {
        return ['name', 'description', 'website', 'status'];
    }
}
