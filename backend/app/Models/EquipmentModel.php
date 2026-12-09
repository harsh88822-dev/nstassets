<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EquipmentModel extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $table = 'models';

    protected $fillable = ['manufacturer_id', 'name', 'description', 'status'];

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function catalogFields(): array
    {
        return ['manufacturer_id', 'name', 'description', 'status'];
    }

    public function catalogRelations(): array
    {
        return ['manufacturer'];
    }
}
