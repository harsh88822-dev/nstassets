<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Distributor extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = [
        'name',
        'code',
        'contact_person',
        'email',
        'phone',
        'billing_address',
        'billing_state',
        'billing_city',
        'status',
    ];

    public function catalogFields(): array
    {
        return ['name', 'code', 'contact_person', 'email', 'phone', 'billing_address', 'billing_state', 'billing_city', 'status'];
    }
}
