<?php

namespace App\Models;

use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerPo extends Model
{
    use SoftDeletes, TracksActor;

    protected $fillable = [
        'po_number',
        'purchase_order_number',
        'purchase_order_date',
        'tender_no',
        'tender_description',
        'customer_id',
        'customer_contact_person',
        'customer_email',
        'customer_phone',
        'end_customer_id',
        'end_customer_contact_person',
        'end_customer_email',
        'end_customer_phone',
        'project_id',
        'total_price',
        'reconciliation_confirmed_at',
        'reconciliation_confirmed_by',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'purchase_order_date' => 'date',
            'total_price' => 'decimal:2',
            'reconciliation_confirmed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function endCustomer(): BelongsTo
    {
        return $this->belongsTo(EndCustomer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerPoItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function displayNumber(): string
    {
        return $this->purchase_order_number ?: $this->po_number;
    }

    /**
     * @param  Builder<CustomerPo>  $query
     * @return Builder<CustomerPo>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->access_scope === 'global') {
            return $query;
        }

        if (in_array($user->access_scope, ['project', 'location_and_project'], true)) {
            $query->whereIn('project_id', $user->projects()->pluck('projects.id'));
        }

        return $query;
    }
}
