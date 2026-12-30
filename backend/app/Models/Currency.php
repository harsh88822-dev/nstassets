<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Currency extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = ['code', 'name', 'symbol', 'is_default', 'status'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function catalogFields(): array
    {
        return ['code', 'name', 'symbol', 'is_default', 'status'];
    }
}
