<?php

namespace Modules\Expense\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    protected $fillable = ['company_id', 'name', 'max_per_claim', 'monthly_limit'];

    protected $casts = [
        'max_per_claim' => 'float',
        'monthly_limit' => 'float',
    ];

    public function claims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class, 'category_id', 'id');
    }
}
