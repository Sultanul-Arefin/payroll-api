<?php

namespace Modules\Notice\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Notice extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_PUBLISHED = 'published';

    public const PRIORITIES = ['normal', 'important', 'urgent'];

    public const TARGET_ALL = 'all';
    public const TARGET_DEPARTMENT = 'department';
    public const TARGET_DESIGNATION = 'designation';
    public const TARGET_USER = 'user';

    protected $fillable = [
        'company_id',
        'title',
        'body',
        'priority',
        'is_pinned',
        'send_email',
        'status',
        'publish_at',
        'published_at',
        'expires_at',
        'attachments',
        'created_by',
    ];

    protected $casts = [
        'is_pinned' => 'boolean',
        'send_email' => 'boolean',
        'attachments' => 'array',
        'publish_at' => 'datetime',
        'published_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function targets(): HasMany
    {
        return $this->hasMany(NoticeTarget::class, 'notice_id', 'id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(NoticeRead::class, 'notice_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('notices.company_id', $companyId);
    }

    /**
     * Published, not expired, and targeted at this user
     * (everyone / their department / their designation / them personally).
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query
            ->where('notices.company_id', $user->company_id)
            ->where('notices.status', self::STATUS_PUBLISHED)
            ->where(function (Builder $q) {
                $q->whereNull('notices.expires_at')->orWhere('notices.expires_at', '>', now());
            })
            ->whereHas('targets', function (Builder $t) use ($user) {
                $t->where(function (Builder $w) use ($user) {
                    $w->where('target_type', self::TARGET_ALL);

                    if ($user->department_id) {
                        $w->orWhere(fn (Builder $x) => $x
                            ->where('target_type', self::TARGET_DEPARTMENT)
                            ->where('target_id', $user->department_id));
                    }
                    if ($user->designation_id) {
                        $w->orWhere(fn (Builder $x) => $x
                            ->where('target_type', self::TARGET_DESIGNATION)
                            ->where('target_id', $user->designation_id));
                    }
                    $w->orWhere(fn (Builder $x) => $x
                        ->where('target_type', self::TARGET_USER)
                        ->where('target_id', $user->id));
                });
            });
    }
}
