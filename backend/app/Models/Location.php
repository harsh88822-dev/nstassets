<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = ['parent_id', 'type', 'name', 'state', 'city', 'code', 'address', 'status'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Location::class, 'parent_id');
    }

    public function catalogFields(): array
    {
        return ['parent_id', 'type', 'name', 'state', 'city', 'code', 'address', 'status'];
    }

    public function catalogRelations(): array
    {
        return ['parent'];
    }
}
