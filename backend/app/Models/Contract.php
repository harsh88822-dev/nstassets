<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contract extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = [
        'contract_number',
        'customer_id',
        'project_id',
        'start_date',
        'end_date',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function catalogFields(): array
    {
        return ['contract_number', 'customer_id', 'project_id', 'start_date', 'end_date', 'description', 'status'];
    }

    public function catalogRelations(): array
    {
        return ['customer', 'project'];
    }
}
