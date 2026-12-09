<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'asset_code',
        'qr_reference',
        'product_type_id',
        'project_id',
        'category_id',
        'subcategory_id',
        'manufacturer_id',
        'model_id',
        'location_id',
        'customer_id',
        'contract_id',
        'asset_status_id',
        'assigned_to',
        'serial_number',
        'serial_duplicate_override',
        'serial_override_reason',
        'serial_unique_key',
        'warranty_start',
        'warranty_end',
        'purchase_date',
        'purchase_cost',
        'installation_date',
        'description',
        'remarks',
        'ip_address',
        'mac_address',
        'hostname',
        'network_type',
        'rack_number',
        'cabinet_number',
        'port_number',
        'device_configuration',
        'last_maintenance_date',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'serial_duplicate_override' => 'boolean',
            'warranty_start' => 'date',
            'warranty_end' => 'date',
            'purchase_date' => 'date',
            'installation_date' => 'date',
            'last_maintenance_date' => 'date',
            'purchase_cost' => 'decimal:2',
        ];
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function equipmentModel(): BelongsTo
    {
        return $this->belongsTo(EquipmentModel::class, 'model_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function assetStatus(): BelongsTo
    {
        return $this->belongsTo(AssetStatus::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @param  Builder<Asset>  $query
     * @return Builder<Asset>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->access_scope === 'global') {
            return $query;
        }

        if (in_array($user->access_scope, ['location', 'location_and_project'], true)) {
            $query->whereIn('location_id', $user->locations()->pluck('locations.id'));
        }

        if (in_array($user->access_scope, ['project', 'location_and_project'], true)) {
            $query->whereIn('project_id', $user->projects()->pluck('projects.id'));
        }

        return $query;
    }
}
