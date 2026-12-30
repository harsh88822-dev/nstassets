<?php

namespace App\Models;

use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SaasSubscription extends Model
{
    use SoftDeletes, TracksActor;

    protected $fillable = [
        'subscription_id',
        'product_type_id',
        'project_id',
        'category_id',
        'location_id',
        'customer_id',
        'contract_id',
        'contract_number',
        'license_start_date',
        'license_end_date',
        'purchase_date',
        'installation_date',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'license_start_date' => 'date',
            'license_end_date' => 'date',
            'purchase_date' => 'date',
            'installation_date' => 'date',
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

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(EndCustomer::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @param  Builder<SaasSubscription>  $query
     * @return Builder<SaasSubscription>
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
