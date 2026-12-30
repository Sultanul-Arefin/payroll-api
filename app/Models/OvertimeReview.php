<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Attendance\Entities\Attendance;

class OvertimeReview extends Model
{
    public const PENDING = 0;
    public const APPROVED = 1;
    public const REJECTED = 2;

    protected $guarded = ['id'];

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
