<?php

namespace Modules\Expense\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseAuditLog extends Model
{
    public const UPDATED_AT = null; // append-only: rows are never changed

    protected $fillable = [
        'company_id', 'expense_claim_id', 'user_id', 'action', 'from_status', 'to_status', 'changes', 'note', 'ip_address',
    ];

    protected $casts = ['changes' => 'array'];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id', 'id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
