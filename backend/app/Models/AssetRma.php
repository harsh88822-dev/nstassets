<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetRma extends Model
{
    protected $fillable = [
        'asset_id',
        'project_id',
        'old_serial_number',
        'new_serial_number',
        'reason',
        'rma_date',
        'performed_by',
    ];

    protected function casts(): array
    {
        return [
            'rma_date' => 'date',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
