<?php

namespace Modules\Expense\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExpenseClaim extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'resubmitted_from_id', 'category_id', 'title', 'description', 'expense_date', 'amount',
        'approved_amount', 'receipts', 'status', 'reviewed_by', 'reviewed_at', 'review_note',
        'reimbursed_by', 'reimbursed_at', 'payment_method', 'payment_reference',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'receipts' => 'array',
        'reviewed_at' => 'datetime',
        'reimbursed_at' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id', 'id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function reimburser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reimbursed_by', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ExpenseAuditLog::class, 'expense_claim_id', 'id')->orderBy('id');
    }

    /** The new claim that was made from this (rejected) one, if any. */
    public function resubmission(): HasOne
    {
        return $this->hasOne(self::class, 'resubmitted_from_id', 'id');
    }

    public function resubmittedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'resubmitted_from_id', 'id');
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('expense_claims.company_id', $companyId);
    }
}
