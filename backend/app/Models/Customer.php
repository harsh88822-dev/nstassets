<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use PresentsCatalog, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'contact_person',
        'email',
        'phone',
        'address',
        'city',
        'country',
        'status',
    ];

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function catalogFields(): array
    {
        return ['name', 'code', 'contact_person', 'email', 'phone', 'address', 'city', 'country', 'status'];
    }
}
