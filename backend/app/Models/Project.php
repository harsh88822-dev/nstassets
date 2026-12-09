<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use PresentsCatalog, SoftDeletes;

    protected $fillable = ['name', 'code', 'description', 'status'];

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function catalogFields(): array
    {
        return ['name', 'code', 'description', 'status'];
    }
}
