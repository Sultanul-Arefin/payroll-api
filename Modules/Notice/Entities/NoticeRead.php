<?php

namespace Modules\Notice\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NoticeRead extends Model
{
    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = ['notice_id', 'user_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function notice(): BelongsTo
    {
        return $this->belongsTo(Notice::class, 'notice_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
