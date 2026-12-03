<?php

namespace Modules\Asset\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes;

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_ASSIGNED = 'assigned';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_RETIRED = 'retired';
    public const STATUS_LOST = 'lost';

    public const STATUSES = ['available', 'assigned', 'maintenance', 'retired', 'lost'];

    /** Statuses an admin may set by hand. "assigned" only ever comes from assigning. */
    public const MANUAL_STATUSES = ['available', 'maintenance', 'retired', 'lost'];

    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'damaged'];

    protected $fillable = [
        'company_id', 'category_id', 'asset_tag', 'name', 'serial_number', 'brand', 'model',
        'purchase_date', 'purchase_cost', 'warranty_expires_at', 'condition', 'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'warranty_expires_at' => 'date',
        'purchase_cost' => 'decimal:2',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'category_id', 'id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'asset_id', 'id');
    }

    /** The assignment that has not been returned yet (at most one). */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class, 'asset_id', 'id')->whereNull('returned_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('assets.company_id', $companyId);
    }
}
